<?php

/**
 * Catálogo inicial de Patitas Felices.
 *
 * Lo carga el comando `catalogo-inicial:cargar`. Son datos reales y editables
 * de la clínica (no datos de ejemplo): `datos-ejemplo:borrar` no los elimina.
 * Los precios son de referencia en MXN y la clínica los ajusta desde el portal.
 * El comando solo crea lo que falta; nunca modifica ni restaura registros que
 * ya existan o que se hayan dado de baja.
 *
 * Cada producto indica sus atributos filtrables de la tienda: `marca` (de
 * `clasificacion.php`), `contenido`, `etapa_vida` (`Producto::ETAPAS_VIDA`),
 * `tamano_mascota` (`Producto::TAMANOS_MASCOTA`) y `especies` (claves de
 * especie). Las marcas son de referencia: la clínica las ajusta a lo que
 * realmente surte.
 *
 * Cada producto puede indicar `foto`: nombre de un archivo de
 * `database/data/catalogo-inicial/fotos/`. Si el archivo no existe, el
 * producto se crea sin fotografía. Los créditos de cada foto están en
 * `database/data/catalogo-inicial/CREDITOS.md`.
 *
 * @return array{
 *     categorias_servicio: list<string>,
 *     servicios: list<array{codigo: string, categoria: string, nombre: string, descripcion: string, duracion: int, precio: string}>,
 *     categorias_productos: list<string>,
 *     productos: list<array{codigo: string, categoria: string, nombre: string, descripcion: string, unidad: string, costo: string, precio: string, lote: bool, caducidad: bool, foto: string, marca: string, contenido: string, etapa_vida: string, tamano_mascota: string, especies: list<string>}>
 * }
 */
return [
    'categorias_servicio' => [
        'Consultas',
        'Urgencias',
        'Vacunación',
        'Desparasitación',
        'Laboratorio clínico',
        'Imagenología',
        'Cirugías',
        'Odontología',
        'Hospitalización',
        'Estética y baño',
    ],

    'servicios' => [
        ['codigo' => 'SRV-CON-001', 'categoria' => 'Consultas', 'nombre' => 'Consulta general', 'descripcion' => 'Revisión clínica completa de perro o gato con plan de tratamiento.', 'duracion' => 30, 'precio' => '450.00'],
        ['codigo' => 'SRV-CON-002', 'categoria' => 'Consultas', 'nombre' => 'Consulta de seguimiento', 'descripcion' => 'Revisión de la evolución de un tratamiento en curso.', 'duracion' => 20, 'precio' => '300.00'],
        ['codigo' => 'SRV-CON-003', 'categoria' => 'Consultas', 'nombre' => 'Consulta de especialidad', 'descripcion' => 'Valoración por especialidad (dermatología, cardiología, ortopedia u otra).', 'duracion' => 45, 'precio' => '650.00'],
        ['codigo' => 'SRV-CON-004', 'categoria' => 'Consultas', 'nombre' => 'Certificado de salud', 'descripcion' => 'Valoración general y emisión de certificado médico para viaje o trámite.', 'duracion' => 30, 'precio' => '500.00'],
        ['codigo' => 'SRV-URG-001', 'categoria' => 'Urgencias', 'nombre' => 'Consulta de urgencia', 'descripcion' => 'Atención inmediata y estabilización del paciente.', 'duracion' => 45, 'precio' => '800.00'],
        ['codigo' => 'SRV-VAC-001', 'categoria' => 'Vacunación', 'nombre' => 'Vacuna múltiple canina', 'descripcion' => 'Aplicación de vacuna polivalente para perro con registro en cartilla.', 'duracion' => 20, 'precio' => '450.00'],
        ['codigo' => 'SRV-VAC-002', 'categoria' => 'Vacunación', 'nombre' => 'Vacuna antirrábica', 'descripcion' => 'Aplicación de vacuna contra la rabia para perro o gato.', 'duracion' => 15, 'precio' => '250.00'],
        ['codigo' => 'SRV-VAC-003', 'categoria' => 'Vacunación', 'nombre' => 'Vacuna triple felina', 'descripcion' => 'Aplicación de vacuna triple para gato con registro en cartilla.', 'duracion' => 20, 'precio' => '450.00'],
        ['codigo' => 'SRV-VAC-004', 'categoria' => 'Vacunación', 'nombre' => 'Vacuna contra leucemia felina', 'descripcion' => 'Aplicación de vacuna contra leucemia felina.', 'duracion' => 20, 'precio' => '550.00'],
        ['codigo' => 'SRV-DES-001', 'categoria' => 'Desparasitación', 'nombre' => 'Desparasitación interna', 'descripcion' => 'Valoración y desparasitación oral según peso.', 'duracion' => 15, 'precio' => '200.00'],
        ['codigo' => 'SRV-DES-002', 'categoria' => 'Desparasitación', 'nombre' => 'Desparasitación externa', 'descripcion' => 'Aplicación de antipulgas y garrapaticida según peso.', 'duracion' => 15, 'precio' => '250.00'],
        ['codigo' => 'SRV-LAB-001', 'categoria' => 'Laboratorio clínico', 'nombre' => 'Hemograma completo', 'descripcion' => 'Toma de muestra y biometría hemática.', 'duracion' => 15, 'precio' => '450.00'],
        ['codigo' => 'SRV-LAB-002', 'categoria' => 'Laboratorio clínico', 'nombre' => 'Química sanguínea', 'descripcion' => 'Perfil bioquímico para valorar función renal y hepática.', 'duracion' => 15, 'precio' => '750.00'],
        ['codigo' => 'SRV-LAB-003', 'categoria' => 'Laboratorio clínico', 'nombre' => 'Examen general de orina', 'descripcion' => 'Análisis físico, químico y microscópico de orina.', 'duracion' => 15, 'precio' => '350.00'],
        ['codigo' => 'SRV-LAB-004', 'categoria' => 'Laboratorio clínico', 'nombre' => 'Examen coproparasitoscópico', 'descripcion' => 'Búsqueda de parásitos intestinales en heces.', 'duracion' => 15, 'precio' => '250.00'],
        ['codigo' => 'SRV-LAB-005', 'categoria' => 'Laboratorio clínico', 'nombre' => 'Prueba rápida de parvovirus', 'descripcion' => 'Prueba diagnóstica rápida de parvovirus canino.', 'duracion' => 20, 'precio' => '550.00'],
        ['codigo' => 'SRV-LAB-006', 'categoria' => 'Laboratorio clínico', 'nombre' => 'Prueba de leucemia e inmunodeficiencia felina', 'descripcion' => 'Prueba diagnóstica rápida para gato.', 'duracion' => 20, 'precio' => '650.00'],
        ['codigo' => 'SRV-IMG-001', 'categoria' => 'Imagenología', 'nombre' => 'Radiografía', 'descripcion' => 'Estudio radiográfico con interpretación (por proyección).', 'duracion' => 30, 'precio' => '650.00'],
        ['codigo' => 'SRV-IMG-002', 'categoria' => 'Imagenología', 'nombre' => 'Ultrasonido abdominal', 'descripcion' => 'Estudio ecográfico abdominal con interpretación.', 'duracion' => 40, 'precio' => '850.00'],
        ['codigo' => 'SRV-CIR-001', 'categoria' => 'Cirugías', 'nombre' => 'Esterilización de gata', 'descripcion' => 'Ovariohisterectomía con valoración prequirúrgica.', 'duracion' => 90, 'precio' => '1800.00'],
        ['codigo' => 'SRV-CIR-002', 'categoria' => 'Cirugías', 'nombre' => 'Castración de gato', 'descripcion' => 'Orquiectomía con valoración prequirúrgica.', 'duracion' => 60, 'precio' => '1100.00'],
        ['codigo' => 'SRV-CIR-003', 'categoria' => 'Cirugías', 'nombre' => 'Esterilización de perra', 'descripcion' => 'Ovariohisterectomía con valoración prequirúrgica.', 'duracion' => 120, 'precio' => '2600.00'],
        ['codigo' => 'SRV-CIR-004', 'categoria' => 'Cirugías', 'nombre' => 'Castración de perro', 'descripcion' => 'Orquiectomía con valoración prequirúrgica.', 'duracion' => 90, 'precio' => '1900.00'],
        ['codigo' => 'SRV-ODO-001', 'categoria' => 'Odontología', 'nombre' => 'Limpieza dental con ultrasonido', 'descripcion' => 'Profilaxis dental bajo anestesia con valoración previa.', 'duracion' => 75, 'precio' => '1600.00'],
        ['codigo' => 'SRV-HOS-001', 'categoria' => 'Hospitalización', 'nombre' => 'Hospitalización por día', 'descripcion' => 'Estancia de 24 horas con monitoreo y manejo de medicamentos.', 'duracion' => 30, 'precio' => '900.00'],
        ['codigo' => 'SRV-EST-001', 'categoria' => 'Estética y baño', 'nombre' => 'Baño para perro chico', 'descripcion' => 'Baño, secado y cepillado para perro de hasta 10 kg.', 'duracion' => 60, 'precio' => '300.00'],
        ['codigo' => 'SRV-EST-002', 'categoria' => 'Estética y baño', 'nombre' => 'Baño para perro mediano', 'descripcion' => 'Baño, secado y cepillado para perro de 10 a 25 kg.', 'duracion' => 75, 'precio' => '380.00'],
        ['codigo' => 'SRV-EST-003', 'categoria' => 'Estética y baño', 'nombre' => 'Baño para perro grande', 'descripcion' => 'Baño, secado y cepillado para perro de más de 25 kg.', 'duracion' => 90, 'precio' => '480.00'],
        ['codigo' => 'SRV-EST-004', 'categoria' => 'Estética y baño', 'nombre' => 'Baño para gato', 'descripcion' => 'Baño, secado y cepillado para gato.', 'duracion' => 60, 'precio' => '350.00'],
        ['codigo' => 'SRV-EST-005', 'categoria' => 'Estética y baño', 'nombre' => 'Corte de pelo', 'descripcion' => 'Corte de pelo de raza o higiénico, incluye baño.', 'duracion' => 90, 'precio' => '450.00'],
        ['codigo' => 'SRV-EST-006', 'categoria' => 'Estética y baño', 'nombre' => 'Corte de uñas', 'descripcion' => 'Recorte y limado de uñas.', 'duracion' => 15, 'precio' => '120.00'],
        ['codigo' => 'SRV-EST-007', 'categoria' => 'Estética y baño', 'nombre' => 'Limpieza de oídos', 'descripcion' => 'Limpieza de conducto auditivo externo.', 'duracion' => 15, 'precio' => '150.00'],
    ],

    'categorias_productos' => [
        'Alimento para perro',
        'Alimento para gato',
        'Premios y snacks',
        'Juguetes',
        'Correas, collares y arneses',
        'Camas y descanso',
        'Platos y bebederos',
        'Transportadoras',
        'Higiene y aseo',
        'Arena y areneros',
        'Antipulgas y desparasitantes',
        'Suplementos y vitaminas',
        'Ropa y accesorios',
        'Placas e identificación',
        'Rascadores y gimnasios',
        'Medicamentos',
        'Vacunas y biológicos',
        'Material de curación',
        'Insumos quirúrgicos',
    ],

    'productos' => [
        ['codigo' => 'TDA-ALP-001', 'categoria' => 'Alimento para perro', 'nombre' => 'Croqueta para perro adulto, bolsa de 4 kg', 'descripcion' => 'Alimento seco balanceado para perro adulto de todas las razas.', 'unidad' => 'bolsa', 'costo' => '420.00', 'precio' => '599.00', 'lote' => true, 'caducidad' => true, 'foto' => 'croqueta-perro-adulto.webp', 'marca' => 'Nupec', 'contenido' => '4 kg', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-ALP-002', 'categoria' => 'Alimento para perro', 'nombre' => 'Croqueta para cachorro, bolsa de 2 kg', 'descripcion' => 'Alimento seco para cachorro con DHA y croqueta pequeña.', 'unidad' => 'bolsa', 'costo' => '260.00', 'precio' => '379.00', 'lote' => true, 'caducidad' => true, 'foto' => 'croqueta-cachorro.webp', 'marca' => 'Nupec', 'contenido' => '2 kg', 'etapa_vida' => 'cachorro', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-ALP-003', 'categoria' => 'Alimento para perro', 'nombre' => 'Alimento húmedo para perro, lata de 375 g', 'descripcion' => 'Paté de pollo con verduras para perro adulto.', 'unidad' => 'lata', 'costo' => '32.00', 'precio' => '49.00', 'lote' => true, 'caducidad' => true, 'foto' => 'lata-perro.webp', 'marca' => 'Pedigree', 'contenido' => '375 g', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-ALG-001', 'categoria' => 'Alimento para gato', 'nombre' => 'Croqueta para gato adulto, bolsa de 3 kg', 'descripcion' => 'Alimento seco balanceado para gato adulto con control de bolas de pelo.', 'unidad' => 'bolsa', 'costo' => '380.00', 'precio' => '549.00', 'lote' => true, 'caducidad' => true, 'foto' => 'croqueta-gato-adulto.webp', 'marca' => 'Nupec', 'contenido' => '3 kg', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-ALG-002', 'categoria' => 'Alimento para gato', 'nombre' => 'Croqueta para gatito, bolsa de 1.5 kg', 'descripcion' => 'Alimento seco para gatito en crecimiento.', 'unidad' => 'bolsa', 'costo' => '210.00', 'precio' => '309.00', 'lote' => true, 'caducidad' => true, 'foto' => 'croqueta-gatito.webp', 'marca' => 'Nupec', 'contenido' => '1.5 kg', 'etapa_vida' => 'cachorro', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-ALG-003', 'categoria' => 'Alimento para gato', 'nombre' => 'Alimento húmedo para gato, sobre de 85 g', 'descripcion' => 'Trozos en salsa sabor atún para gato adulto.', 'unidad' => 'sobre', 'costo' => '15.00', 'precio' => '24.00', 'lote' => true, 'caducidad' => true, 'foto' => 'sobre-gato.webp', 'marca' => 'Whiskas', 'contenido' => '85 g', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-PRE-001', 'categoria' => 'Premios y snacks', 'nombre' => 'Premios de entrenamiento para perro, 200 g', 'descripcion' => 'Bocadillos suaves y pequeños para premiar en el entrenamiento.', 'unidad' => 'bolsa', 'costo' => '55.00', 'precio' => '89.00', 'lote' => true, 'caducidad' => true, 'foto' => 'premios-perro.webp', 'marca' => 'Purina', 'contenido' => '200 g', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-PRE-002', 'categoria' => 'Premios y snacks', 'nombre' => 'Hueso dental para perro', 'descripcion' => 'Premio masticable que ayuda a reducir el sarro.', 'unidad' => 'pieza', 'costo' => '22.00', 'precio' => '39.00', 'lote' => true, 'caducidad' => true, 'foto' => 'hueso-dental.webp', 'marca' => 'Pedigree', 'contenido' => '1 pieza', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'mediana', 'especies' => ['perro']],
        ['codigo' => 'TDA-PRE-003', 'categoria' => 'Premios y snacks', 'nombre' => 'Snack cremoso para gato, 4 piezas', 'descripcion' => 'Premio cremoso en tubo para dar directamente o sobre el alimento.', 'unidad' => 'paquete', 'costo' => '38.00', 'precio' => '65.00', 'lote' => true, 'caducidad' => true, 'foto' => 'snack-gato.webp', 'marca' => 'Inaba', 'contenido' => '4 tubos de 14 g', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-JUG-001', 'categoria' => 'Juguetes', 'nombre' => 'Pelota de caucho resistente', 'descripcion' => 'Pelota que rebota para juego de buscar; apta para mordida fuerte.', 'unidad' => 'pieza', 'costo' => '45.00', 'precio' => '85.00', 'lote' => false, 'caducidad' => false, 'foto' => 'pelota.webp', 'marca' => 'Kong', 'contenido' => 'Talla M (7 cm)', 'etapa_vida' => 'todas', 'tamano_mascota' => 'mediana', 'especies' => ['perro']],
        ['codigo' => 'TDA-JUG-002', 'categoria' => 'Juguetes', 'nombre' => 'Cuerda para morder', 'descripcion' => 'Juguete de cuerda de algodón para jalar y morder.', 'unidad' => 'pieza', 'costo' => '40.00', 'precio' => '79.00', 'lote' => false, 'caducidad' => false, 'foto' => 'cuerda.webp', 'marca' => 'Trixie', 'contenido' => '40 cm', 'etapa_vida' => 'todas', 'tamano_mascota' => 'mediana', 'especies' => ['perro']],
        ['codigo' => 'TDA-JUG-003', 'categoria' => 'Juguetes', 'nombre' => 'Peluche con sonido para perro', 'descripcion' => 'Peluche suave con chillador interno.', 'unidad' => 'pieza', 'costo' => '60.00', 'precio' => '119.00', 'lote' => false, 'caducidad' => false, 'foto' => 'peluche.webp', 'marca' => 'Trixie', 'contenido' => '25 cm', 'etapa_vida' => 'todas', 'tamano_mascota' => 'chica', 'especies' => ['perro']],
        ['codigo' => 'TDA-JUG-004', 'categoria' => 'Juguetes', 'nombre' => 'Varita con plumas para gato', 'descripcion' => 'Caña con plumas para estimular el juego de caza.', 'unidad' => 'pieza', 'costo' => '30.00', 'precio' => '59.00', 'lote' => false, 'caducidad' => false, 'foto' => 'varita-plumas.webp', 'marca' => 'Trixie', 'contenido' => '1 pieza', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-JUG-005', 'categoria' => 'Rascadores y gimnasios', 'nombre' => 'Rascador con poste para gato', 'descripcion' => 'Poste de sisal con base estable para afilar uñas.', 'unidad' => 'pieza', 'costo' => '260.00', 'precio' => '449.00', 'lote' => false, 'caducidad' => false, 'foto' => 'rascador.webp', 'marca' => 'Fancy Pets', 'contenido' => '60 cm de alto', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-COR-001', 'categoria' => 'Correas, collares y arneses', 'nombre' => 'Correa de nylon de 1.5 m', 'descripcion' => 'Correa resistente con mosquetón metálico.', 'unidad' => 'pieza', 'costo' => '75.00', 'precio' => '139.00', 'lote' => false, 'caducidad' => false, 'foto' => 'correa.webp', 'marca' => 'Fancy Pets', 'contenido' => '1.5 m', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-COR-002', 'categoria' => 'Correas, collares y arneses', 'nombre' => 'Collar ajustable', 'descripcion' => 'Collar de nylon ajustable con hebilla de liberación rápida.', 'unidad' => 'pieza', 'costo' => '50.00', 'precio' => '99.00', 'lote' => false, 'caducidad' => false, 'foto' => 'collar.webp', 'marca' => 'Fancy Pets', 'contenido' => 'Talla M (35–50 cm)', 'etapa_vida' => 'todas', 'tamano_mascota' => 'mediana', 'especies' => ['perro']],
        ['codigo' => 'TDA-COR-003', 'categoria' => 'Correas, collares y arneses', 'nombre' => 'Arnés acolchado', 'descripcion' => 'Arnés de pecho acolchado que reparte la presión al pasear.', 'unidad' => 'pieza', 'costo' => '150.00', 'precio' => '269.00', 'lote' => false, 'caducidad' => false, 'foto' => 'arnes.webp', 'marca' => 'Fancy Pets', 'contenido' => 'Talla M', 'etapa_vida' => 'todas', 'tamano_mascota' => 'mediana', 'especies' => ['perro']],
        ['codigo' => 'TDA-CAM-001', 'categoria' => 'Camas y descanso', 'nombre' => 'Cama acolchada mediana', 'descripcion' => 'Cama redonda con bordes elevados y funda lavable.', 'unidad' => 'pieza', 'costo' => '320.00', 'precio' => '549.00', 'lote' => false, 'caducidad' => false, 'foto' => 'cama.webp', 'marca' => 'Fancy Pets', 'contenido' => '70 × 55 cm', 'etapa_vida' => 'todas', 'tamano_mascota' => 'mediana', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-CAM-002', 'categoria' => 'Camas y descanso', 'nombre' => 'Cobija suave para mascota', 'descripcion' => 'Cobija de felpa ligera para cama o transportadora.', 'unidad' => 'pieza', 'costo' => '90.00', 'precio' => '169.00', 'lote' => false, 'caducidad' => false, 'foto' => 'cobija.webp', 'marca' => 'Fancy Pets', 'contenido' => '100 × 70 cm', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-PLA-001', 'categoria' => 'Platos y bebederos', 'nombre' => 'Plato de acero inoxidable', 'descripcion' => 'Plato antiderrapante para agua o alimento.', 'unidad' => 'pieza', 'costo' => '55.00', 'precio' => '99.00', 'lote' => false, 'caducidad' => false, 'foto' => 'plato.webp', 'marca' => 'Petmate', 'contenido' => '700 ml', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-PLA-002', 'categoria' => 'Platos y bebederos', 'nombre' => 'Bebedero tipo fuente', 'descripcion' => 'Fuente de agua con filtro que estimula la hidratación.', 'unidad' => 'pieza', 'costo' => '330.00', 'precio' => '569.00', 'lote' => false, 'caducidad' => false, 'foto' => 'fuente.webp', 'marca' => 'Catit', 'contenido' => '2 L', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['gato', 'perro']],
        ['codigo' => 'TDA-TRA-001', 'categoria' => 'Transportadoras', 'nombre' => 'Transportadora rígida mediana', 'descripcion' => 'Transportadora de plástico con puerta metálica y ventilación.', 'unidad' => 'pieza', 'costo' => '480.00', 'precio' => '799.00', 'lote' => false, 'caducidad' => false, 'foto' => 'transportadora.webp', 'marca' => 'Petmate', 'contenido' => 'Mediana (hasta 11 kg)', 'etapa_vida' => 'todas', 'tamano_mascota' => 'mediana', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-HIG-001', 'categoria' => 'Higiene y aseo', 'nombre' => 'Shampoo de avena, 500 ml', 'descripcion' => 'Shampoo suave para piel sensible de perro y gato.', 'unidad' => 'frasco', 'costo' => '75.00', 'precio' => '135.00', 'lote' => true, 'caducidad' => true, 'foto' => 'shampoo.webp', 'marca' => 'Hartz', 'contenido' => '500 ml', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-HIG-002', 'categoria' => 'Higiene y aseo', 'nombre' => 'Cepillo de cerdas suaves', 'descripcion' => 'Cepillo para retirar pelo muerto y dar brillo.', 'unidad' => 'pieza', 'costo' => '55.00', 'precio' => '99.00', 'lote' => false, 'caducidad' => false, 'foto' => 'cepillo.webp', 'marca' => 'Trixie', 'contenido' => '1 pieza', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-HIG-003', 'categoria' => 'Higiene y aseo', 'nombre' => 'Toallitas húmedas para mascota, 80 piezas', 'descripcion' => 'Toallitas sin alcohol para patas y pelaje.', 'unidad' => 'paquete', 'costo' => '45.00', 'precio' => '79.00', 'lote' => true, 'caducidad' => true, 'foto' => 'toallitas.webp', 'marca' => 'Hartz', 'contenido' => '80 piezas', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro', 'gato']],
        ['codigo' => 'TDA-HIG-004', 'categoria' => 'Higiene y aseo', 'nombre' => 'Bolsas para desechos, 4 rollos', 'descripcion' => 'Rollos de bolsas resistentes para recoger desechos en el paseo.', 'unidad' => 'paquete', 'costo' => '35.00', 'precio' => '65.00', 'lote' => false, 'caducidad' => false, 'foto' => 'bolsas-desechos.webp', 'marca' => 'Fancy Pets', 'contenido' => '4 rollos (60 bolsas)', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-ARE-001', 'categoria' => 'Arena y areneros', 'nombre' => 'Arena aglutinante para gato, 10 kg', 'descripcion' => 'Arena que forma grumos firmes y controla olores.', 'unidad' => 'bolsa', 'costo' => '150.00', 'precio' => '249.00', 'lote' => false, 'caducidad' => false, 'foto' => 'arena.webp', 'marca' => 'Tidy Cats', 'contenido' => '10 kg', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-ARE-002', 'categoria' => 'Arena y areneros', 'nombre' => 'Arenero con borde alto', 'descripcion' => 'Arenero de plástico con borde que evita derrames.', 'unidad' => 'pieza', 'costo' => '140.00', 'precio' => '239.00', 'lote' => false, 'caducidad' => false, 'foto' => 'arenero.webp', 'marca' => 'Petmate', 'contenido' => '50 × 38 cm', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-ANT-001', 'categoria' => 'Antipulgas y desparasitantes', 'nombre' => 'Pipeta antipulgas para perro de 10 a 20 kg', 'descripcion' => 'Pipeta de uso externo contra pulgas y garrapatas. De venta libre; consulta la dosis con tu veterinario.', 'unidad' => 'pieza', 'costo' => '130.00', 'precio' => '229.00', 'lote' => true, 'caducidad' => true, 'foto' => 'pipeta-perro.webp', 'marca' => 'Frontline', 'contenido' => '1 pipeta (10 a 20 kg)', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'mediana', 'especies' => ['perro']],
        ['codigo' => 'TDA-ANT-002', 'categoria' => 'Antipulgas y desparasitantes', 'nombre' => 'Pipeta antipulgas para gato', 'descripcion' => 'Pipeta de uso externo contra pulgas para gato. De venta libre; consulta la dosis con tu veterinario.', 'unidad' => 'pieza', 'costo' => '115.00', 'precio' => '199.00', 'lote' => true, 'caducidad' => true, 'foto' => 'pipeta-gato.webp', 'marca' => 'Frontline', 'contenido' => '1 pipeta', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'todas', 'especies' => ['gato']],
        ['codigo' => 'TDA-ANT-003', 'categoria' => 'Antipulgas y desparasitantes', 'nombre' => 'Collar antipulgas', 'descripcion' => 'Collar repelente de pulgas y garrapatas de uso prolongado.', 'unidad' => 'pieza', 'costo' => '120.00', 'precio' => '219.00', 'lote' => true, 'caducidad' => true, 'foto' => 'collar-antipulgas.webp', 'marca' => 'Hartz', 'contenido' => 'Ajustable hasta 50 cm', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-ANT-004', 'categoria' => 'Antipulgas y desparasitantes', 'nombre' => 'Desparasitante oral para perro, 2 tabletas', 'descripcion' => 'Desparasitante interno de amplio espectro. De venta libre; consulta la dosis con tu veterinario.', 'unidad' => 'caja', 'costo' => '90.00', 'precio' => '159.00', 'lote' => true, 'caducidad' => true, 'foto' => 'desparasitante.webp', 'marca' => 'Drontal', 'contenido' => '2 tabletas', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-SUP-001', 'categoria' => 'Suplementos y vitaminas', 'nombre' => 'Suplemento articular para perro, 60 tabletas', 'descripcion' => 'Suplemento con glucosamina y condroitina para articulaciones.', 'unidad' => 'frasco', 'costo' => '240.00', 'precio' => '399.00', 'lote' => true, 'caducidad' => true, 'foto' => 'suplemento.webp', 'marca' => 'Virbac', 'contenido' => '60 tabletas', 'etapa_vida' => 'senior', 'tamano_mascota' => 'todas', 'especies' => ['perro']],
        ['codigo' => 'TDA-ROP-001', 'categoria' => 'Ropa y accesorios', 'nombre' => 'Suéter tejido para perro', 'descripcion' => 'Suéter abrigador para perro de talla chica o mediana.', 'unidad' => 'pieza', 'costo' => '110.00', 'precio' => '199.00', 'lote' => false, 'caducidad' => false, 'foto' => 'sueter.webp', 'marca' => 'Fancy Pets', 'contenido' => 'Talla M', 'etapa_vida' => 'todas', 'tamano_mascota' => 'chica', 'especies' => ['perro']],
        ['codigo' => 'TDA-ROP-002', 'categoria' => 'Placas e identificación', 'nombre' => 'Placa de identificación', 'descripcion' => 'Placa metálica para grabar el nombre y teléfono de la mascota.', 'unidad' => 'pieza', 'costo' => '45.00', 'precio' => '89.00', 'lote' => false, 'caducidad' => false, 'foto' => 'placa.webp', 'marca' => 'Fancy Pets', 'contenido' => '1 pieza', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas', 'especies' => ['perro', 'gato']],
    ],
];
