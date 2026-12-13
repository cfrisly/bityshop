{{-- Formularios con data-un-solo-envio: al primer clic se bloquea el botón y muestra «Enviando…»,
     así un segundo clic (mientras se mandan los correos) no crea otra tarjeta o cupón. --}}
@once
<script>
(function () {
    document.addEventListener('submit', function (e) {
        var form = e.target;
        // Si el envío se canceló (por ejemplo, en la ventana «¿Autorizar…?») no se bloquea nada
        if (e.defaultPrevented || !form.matches('form[data-un-solo-envio]')) return;
        if (form.dataset.enviando === '1') { e.preventDefault(); return; }
        form.dataset.enviando = '1';
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (b) {
            b.disabled = true;
            if (b.dataset.enviandoTexto) b.textContent = b.dataset.enviandoTexto;
        });
    });
    // Si el navegador regresa a esta página (botón Atrás), el formulario vuelve a funcionar
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-un-solo-envio]').forEach(function (f) {
            f.dataset.enviando = '';
            f.querySelectorAll('button').forEach(function (b) { b.disabled = false; if (b.dataset.textoOriginal) b.textContent = b.dataset.textoOriginal; });
        });
    });
    document.querySelectorAll('form[data-un-solo-envio] button[data-enviando-texto]').forEach(function (b) { b.dataset.textoOriginal = b.textContent; });
})();
</script>
@endonce
