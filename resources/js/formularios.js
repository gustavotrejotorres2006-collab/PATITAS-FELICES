/**
 * Comportamientos de formulario compartidos (Alpine CSP: solo métodos y propiedades).
 */
export function registrarFormularios(Alpine) {
    // Botón «Mostrar contraseña» de x-campo-contrasena: alterna el tipo del campo.
    Alpine.data('contrasenaVisible', () => ({
        visible: false,

        alternar() {
            this.visible = !this.visible;
            this.$refs.campo.type = this.visible ? 'text' : 'password';
            this.$refs.campo.focus();
        },

        get etiqueta() {
            return this.visible ? 'Ocultar contraseña' : 'Mostrar contraseña';
        },

        get oculta() {
            return !this.visible;
        },
    }));
}
