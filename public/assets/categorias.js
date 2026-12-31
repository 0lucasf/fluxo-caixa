// Esconde categoria que não combina com o tipo escolhido.
// É só conforto: o servidor confere de novo.
function trocarCategorias() {
    var tipo = document.getElementById('tipo').value;
    // Conta a pagar usa categoria de saída; a receber, de entrada.
    // Lançamento já vem como entrada/saída.
    var mapa = { pagar: 'saida', receber: 'entrada' };
    var tipoCategoria = mapa[tipo] || tipo;
    document.querySelectorAll('#categoria_id option[data-tipo]').forEach(function (op) {
        op.hidden = op.dataset.tipo !== tipoCategoria;
        if (op.hidden && op.selected) {
            document.getElementById('categoria_id').value = '';
        }
    });
}
document.getElementById('tipo').addEventListener('change', trocarCategorias);
trocarCategorias();
