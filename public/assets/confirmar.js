// Confirmação antes de enviar (data-confirm) e botão de imprimir
// (data-imprimir), sem script inline — a CSP só aceita script
// do próprio site.
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (evento) {
        if (!window.confirm(form.dataset.confirm)) {
            evento.preventDefault();
        }
    });
});
document.querySelectorAll('[data-imprimir]').forEach(function (botao) {
    botao.addEventListener('click', function () { window.print(); });
});
