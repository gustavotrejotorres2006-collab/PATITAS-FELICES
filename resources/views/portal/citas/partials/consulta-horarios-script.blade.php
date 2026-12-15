{{--
    Consulta de horarios disponibles (mejora progresiva) compartida por el formulario de nueva
    cita y el de reprogramación. Define window.crearConsultaHorarios(opciones), que conecta:

    - bloque: contenedor oculto (hidden) que se muestra al activar la consulta.
    - inputFecha: día a consultar (sin «name», no se envía).
    - boton: botón «Consultar horarios».
    - estado: párrafo aria-live para los mensajes.
    - lista: contenedor de los horarios (botones con aria-pressed).
    - inputInicio: campo datetime-local «inicio» que se rellena al elegir un horario.
    - url: endpoint portal.citas.horarios-disponibles.
    - construirConsulta(): devuelve { faltantes: string[], parametros: [nombre, valor][] }.
    - mensajeSinHorarios (opcional): texto cuando el día no tiene horarios.

    Devuelve { invalidar, activar }. Todo el DOM se crea con createElement/textContent (sin innerHTML).
--}}
<script nonce="{{ Vite::cspNonce() }}">
    window.crearConsultaHorarios = window.crearConsultaHorarios || (({
        bloque,
        inputFecha,
        boton,
        estado,
        lista,
        inputInicio,
        url,
        construirConsulta,
        mensajeSinHorarios = 'No hay horarios disponibles ese día para el profesional y los servicios elegidos.',
    }) => {
        const cabeceras = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        const claseChipHorario = 'inline-flex min-h-11 min-w-20 items-center justify-center rounded-full border border-outline-variant bg-surface px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary aria-pressed:border-primary aria-pressed:bg-primary-container aria-pressed:text-on-primary aria-pressed:hover:bg-primary';
        let controladorHorarios = null;
        let fechaHorariosMostrados = '';

        const formatearFecha = (fecha) => {
            const partes = /^(\d{4})-(\d{2})-(\d{2})$/.exec(fecha);
            return partes ? `${partes[3]}/${partes[2]}/${partes[1]}` : fecha;
        };

        const unirConY = (elementos) => elementos.length > 1
            ? `${elementos.slice(0, -1).join(', ')} y ${elementos[elementos.length - 1]}`
            : (elementos[0] ?? '');

        /* Marca como pulsado solo el horario que coincide con el valor actual de «inicio». */
        const sincronizarHorarioMarcado = () => {
            Array.from(lista.children).forEach((chip) => {
                chip.setAttribute('aria-pressed', String(inputInicio.value === `${fechaHorariosMostrados}T${chip.dataset.hora}`));
            });
        };

        /*
         * Descarta los horarios mostrados (y cualquier consulta en curso) cuando cambian los
         * datos de los que dependen, para no ofrecer resultados obsoletos.
         */
        const invalidar = () => {
            const habiaResultados = lista.childElementCount > 0 || controladorHorarios !== null;
            controladorHorarios?.abort();
            controladorHorarios = null;
            fechaHorariosMostrados = '';
            lista.replaceChildren();
            bloque.removeAttribute('aria-busy');
            estado.textContent = habiaResultados ? 'Los datos de la cita cambiaron. Vuelve a consultar los horarios disponibles.' : '';
        };

        /* Extrae el primer mensaje comprensible de una respuesta de validación 422. */
        const primerMensajeValidacion = async (respuesta) => {
            try {
                const cuerpo = await respuesta.json();
                const primerError = Object.values(cuerpo?.errors ?? {}).flat().find((mensaje) => typeof mensaje === 'string');
                return primerError || (typeof cuerpo?.message === 'string' && cuerpo.message) || null;
            } catch {
                return null;
            }
        };

        const seleccionarHorario = (fecha, hora) => {
            inputInicio.value = `${fecha}T${hora}`;
            inputInicio.removeAttribute('aria-invalid');
            inputInicio.dispatchEvent(new Event('change', { bubbles: true }));
            sincronizarHorarioMarcado();
            estado.textContent = `Horario seleccionado: ${formatearFecha(fecha)} a las ${hora}.`;
        };

        const mostrarHorarios = (fecha, horarios, duracionMinutos) => {
            fechaHorariosMostrados = fecha;
            lista.setAttribute('aria-label', `Horarios disponibles el ${formatearFecha(fecha)}`);

            const chips = horarios.map((hora) => {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = claseChipHorario;
                chip.dataset.hora = hora;
                chip.textContent = hora;
                chip.setAttribute('aria-pressed', 'false');
                chip.addEventListener('click', () => seleccionarHorario(fecha, hora));
                return chip;
            });

            lista.replaceChildren(...chips);
            sincronizarHorarioMarcado();

            const duracion = Number.isInteger(duracionMinutos) ? ` (duración estimada: ${duracionMinutos} min)` : '';
            estado.textContent = horarios.length === 1
                ? `1 horario disponible el ${formatearFecha(fecha)}${duracion}. Selecciónalo para usarlo.`
                : `${horarios.length} horarios disponibles el ${formatearFecha(fecha)}${duracion}. Selecciona uno.`;
        };

        const consultar = async () => {
            invalidar();

            const fecha = inputFecha.value;
            const { faltantes = [], parametros = [] } = construirConsulta() ?? {};

            if (! /^\d{4}-\d{2}-\d{2}$/.test(fecha)) {
                faltantes.push('indicar el día de la cita');
            }

            if (faltantes.length > 0) {
                estado.textContent = `Para consultar horarios falta ${unirConY(faltantes)}.`;
                return;
            }

            const controlador = new AbortController();
            controladorHorarios = controlador;
            bloque.setAttribute('aria-busy', 'true');
            estado.textContent = 'Consultando horarios…';

            try {
                const direccion = new URL(url, window.location.origin);
                parametros.forEach(([nombre, valor]) => direccion.searchParams.append(nombre, valor));
                direccion.searchParams.set('fecha', fecha);

                const respuesta = await fetch(direccion, {
                    headers: cabeceras,
                    credentials: 'same-origin',
                    signal: controlador.signal,
                });

                if (respuesta.status === 422) {
                    const mensaje = await primerMensajeValidacion(respuesta);
                    estado.textContent = mensaje || 'Revisa los datos de la cita e inténtalo de nuevo.';
                    return;
                }

                if (respuesta.status === 429) {
                    estado.textContent = 'Demasiadas consultas, espera un momento e inténtalo de nuevo.';
                    return;
                }

                if (! respuesta.ok) {
                    throw new Error(`HTTP ${respuesta.status}`);
                }

                const { data } = await respuesta.json();
                const horarios = (Array.isArray(data?.horarios) ? data.horarios : [])
                    .filter((hora) => typeof hora === 'string' && /^\d{2}:\d{2}$/.test(hora));

                if (horarios.length === 0) {
                    estado.textContent = mensajeSinHorarios;
                    return;
                }

                mostrarHorarios(fecha, horarios, data?.duracion_minutos);
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }

                estado.textContent = 'No se pudieron consultar los horarios. Revisa tu conexión e inténtalo de nuevo, o escribe la fecha y hora a mano.';
            } finally {
                if (controladorHorarios === controlador) {
                    controladorHorarios = null;
                    bloque.removeAttribute('aria-busy');
                }
            }
        };

        /*
         * Si se escribe «inicio» a mano: un día distinto actualiza el día consultado (y descarta
         * los horarios); el mismo día solo sincroniza el horario marcado.
         */
        const alCambiarInicio = () => {
            const fechaInicio = inputInicio.value.slice(0, 10);

            if (/^\d{4}-\d{2}-\d{2}$/.test(fechaInicio) && fechaInicio !== inputFecha.value) {
                inputFecha.value = fechaInicio;
                invalidar();
                return;
            }

            sincronizarHorarioMarcado();
        };

        /* Conecta los eventos propios de la consulta y muestra el bloque. */
        const activar = () => {
            inputFecha.addEventListener('change', invalidar);
            inputInicio.addEventListener('change', alCambiarInicio);
            boton.addEventListener('click', consultar);
            bloque.hidden = false;
        };

        return { invalidar, activar };
    });
</script>
