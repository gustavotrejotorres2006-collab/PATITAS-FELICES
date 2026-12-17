<script nonce="{{ Vite::cspNonce() }}">
    (function () {
        try {
            document.documentElement.classList.toggle('dark', localStorage.getItem('theme') !== 'light');
        } catch (error) {
            console.warn('No se pudo leer la preferencia de tema.', error);
        }
    })();
</script>
