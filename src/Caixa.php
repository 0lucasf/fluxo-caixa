<?php

/**
 * Regras do fluxo de caixa.
 *
 * A separação que importa: conta a pagar/receber é promessa (tem
 * vencimento, pode atrasar); lançamento é dinheiro que já passou
 * pelo caixa. A baixa de uma conta cria o lançamento correspondente,
 * então o saldo nunca conta dinheiro que ainda não entrou.
 */
class Caixa
{
    public const FORMAS = [
        'dinheiro' => 'Dinheiro',
        'pix'      => 'Pix',
        'cartao'   => 'Cartão',
        'boleto'   => 'Boleto',
        'transferencia' => 'Transferência',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public function categorias(?string $tipo = null): array
    {
        if ($tipo === null) {
            return $this->pdo
                ->query('SELECT * FROM categorias ORDER BY tipo, nome')
                ->fetchAll();
        }
        $stmt = $this->pdo->prepare(
            'SELECT * FROM categorias WHERE tipo = ? ORDER BY nome'
        );
        $stmt->execute([$tipo]);
        return $stmt->fetchAll();
    }

    public function adicionarCategoria(string $nome, string $tipo): ?string
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO categorias (nome, tipo) VALUES (?, ?)'
        );
        $stmt->execute([$nome, $tipo]);
        return $stmt->rowCount() === 0 ? 'Essa categoria já existe.' : null;
    }

    /** Saldo de tudo que já passou pelo caixa, sem recorte de data. */
    public function saldoGeral(): float
    {
        $valor = $this->pdo->query(
            "SELECT COALESCE(SUM(IF(tipo = 'entrada', valor, -valor)), 0)
               FROM lancamentos"
        )->fetchColumn();
        return round((float) $valor, 2);
    }

    /** Entradas, saídas e saldo de um mês (formato AAAA-MM). */
    public function resumoDoMes(string $mes): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT tipo, COALESCE(SUM(valor), 0) AS total
               FROM lancamentos
              WHERE DATE_FORMAT(data, \'%Y-%m\') = ?
              GROUP BY tipo'
        );
        $stmt->execute([$mes]);

        $resumo = ['entrada' => 0.0, 'saida' => 0.0];
        foreach ($stmt->fetchAll() as $linha) {
            $resumo[$linha['tipo']] = round((float) $linha['total'], 2);
        }
        $resumo['saldo'] = round($resumo['entrada'] - $resumo['saida'], 2);
        return $resumo;
    }

    /** Quanto entrou/saiu por categoria no mês, maior primeiro. */
    public function resumoPorCategoria(string $mes): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.tipo, COALESCE(c.nome, \'Sem categoria\') AS categoria,
                    SUM(l.valor) AS total, COUNT(*) AS qtd
               FROM lancamentos l
               LEFT JOIN categorias c ON c.id = l.categoria_id
              WHERE DATE_FORMAT(l.data, \'%Y-%m\') = ?
              GROUP BY l.tipo, c.nome
              ORDER BY l.tipo, total DESC'
        );
        $stmt->execute([$mes]);
        return $stmt->fetchAll();
    }

    public function lancamentos(?string $mes, ?string $tipo, string $busca): array
    {
        $where = [];
        $params = [];
        if ($mes !== null) {
            $where[] = 'DATE_FORMAT(l.data, \'%Y-%m\') = ?';
            $params[] = $mes;
        }
        if ($tipo !== null) {
            $where[] = 'l.tipo = ?';
            $params[] = $tipo;
        }
        if ($busca !== '') {
            $where[] = 'l.descricao LIKE ?';
            $params[] = '%' . escaparLike($busca) . '%';
        }

        $sql = 'SELECT l.*, c.nome AS categoria_nome
                  FROM lancamentos l
                  LEFT JOIN categorias c ON c.id = l.categoria_id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY l.data DESC, l.id DESC LIMIT 300';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function lancar(array $dados): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO lancamentos (tipo, categoria_id, descricao, valor, data, forma_pagamento)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $dados['tipo'], $dados['categoria_id'], $dados['descricao'],
            $dados['valor'], $dados['data'], $dados['forma_pagamento'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Exclui um lançamento avulso. Lançamento que veio da baixa de uma
     * conta não sai por aqui — desfaz-se a baixa, para os dois lados
     * continuarem batendo.
     */
    public function excluirLancamento(int $id): ?string
    {
        $this->pdo->beginTransaction();
        try {
        $stmt = $this->pdo->prepare('SELECT conta_id FROM lancamentos WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $contaId = $stmt->fetchColumn();
        if ($contaId === false) {
            $this->pdo->rollBack();
            return 'Lançamento não encontrado.';
        }
        if ($contaId !== null) {
            $this->pdo->rollBack();
            return 'Esse lançamento veio da baixa de uma conta. Desfaça a baixa na tela de contas.';
        }
        $this->pdo->prepare('DELETE FROM lancamentos WHERE id = ?')->execute([$id]);
        $this->pdo->commit();
        return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function contas(?string $tipo, ?string $status): array
    {
        $where = [];
        $params = [];
        if ($tipo !== null) {
            $where[] = 'ct.tipo = ?';
            $params[] = $tipo;
        }
        if ($status !== null) {
            $where[] = 'ct.status = ?';
            $params[] = $status;
        }

        $sql = 'SELECT ct.*, c.nome AS categoria_nome,
                       (ct.status = \'aberta\' AND ct.vencimento < CURDATE()) AS vencida,
                       DATEDIFF(ct.vencimento, CURDATE()) AS dias
                  FROM contas ct
                  LEFT JOIN categorias c ON c.id = ct.categoria_id'
             . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY FIELD(ct.status, \'aberta\', \'baixada\', \'cancelada\'),
                          ct.vencimento, ct.id
                 LIMIT 300';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Contas abertas vencidas ou vencendo nos próximos 7 dias. */
    public function contasUrgentes(): array
    {
        return $this->pdo->query(
            'SELECT ct.*, c.nome AS categoria_nome,
                    (ct.vencimento < CURDATE()) AS vencida,
                    DATEDIFF(ct.vencimento, CURDATE()) AS dias
               FROM contas ct
               LEFT JOIN categorias c ON c.id = ct.categoria_id
              WHERE ct.status = \'aberta\'
                AND ct.vencimento <= CURDATE() + INTERVAL 7 DAY
              ORDER BY ct.vencimento, ct.id'
        )->fetchAll();
    }

    /** Totais em aberto: quanto tem a pagar e a receber. */
    public function totaisEmAberto(): array
    {
        $linhas = $this->pdo->query(
            'SELECT tipo, COUNT(*) AS qtd, COALESCE(SUM(valor), 0) AS total
               FROM contas
              WHERE status = \'aberta\'
              GROUP BY tipo'
        )->fetchAll();

        $totais = [
            'pagar'   => ['qtd' => 0, 'total' => 0.0],
            'receber' => ['qtd' => 0, 'total' => 0.0],
        ];
        foreach ($linhas as $linha) {
            $totais[$linha['tipo']] = [
                'qtd'   => (int) $linha['qtd'],
                'total' => round((float) $linha['total'], 2),
            ];
        }
        return $totais;
    }

    public function criarConta(array $dados): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO contas (tipo, descricao, categoria_id, valor, vencimento)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $dados['tipo'], $dados['descricao'], $dados['categoria_id'],
            $dados['valor'], $dados['vencimento'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Baixa a conta: marca como paga/recebida e cria o lançamento no
     * caixa, tudo na mesma transação. O valor da baixa pode ser
     * diferente do previsto (juros, desconto) — fica registrado.
     */
    public function baixarConta(int $id, string $data, string $forma, float $valorBaixa): ?string
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT * FROM contas WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $conta = $stmt->fetch();
            if (!$conta) {
                $this->pdo->rollBack();
                return 'Conta não encontrada.';
            }
            if ($conta['status'] !== 'aberta') {
                $this->pdo->rollBack();
                return 'Essa conta já foi ' . ($conta['status'] === 'baixada' ? 'baixada' : 'cancelada') . '.';
            }

            $stmt = $this->pdo->prepare(
                'UPDATE contas
                    SET status = \'baixada\', baixada_em = ?, forma_pagamento = ?,
                        valor_baixa = ?
                  WHERE id = ?'
            );
            $stmt->execute([$data, $forma, $valorBaixa, $id]);

            $stmt = $this->pdo->prepare(
                'INSERT INTO lancamentos
                    (tipo, categoria_id, descricao, valor, data, forma_pagamento, conta_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $conta['tipo'] === 'pagar' ? 'saida' : 'entrada',
                $conta['categoria_id'],
                $conta['descricao'],
                $valorBaixa,
                $data,
                $forma,
                $id,
            ]);

            $this->pdo->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Desfaz a baixa: apaga o lançamento e reabre a conta. */
    public function desfazerBaixa(int $id): ?string
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('SELECT status FROM contas WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $status = $stmt->fetchColumn();
            if ($status === false) {
                $this->pdo->rollBack();
                return 'Conta não encontrada.';
            }
            if ($status !== 'baixada') {
                $this->pdo->rollBack();
                return 'Essa conta não está baixada.';
            }

            $this->pdo->prepare('DELETE FROM lancamentos WHERE conta_id = ?')
                ->execute([$id]);
            $this->pdo->prepare(
                'UPDATE contas
                    SET status = \'aberta\', baixada_em = NULL,
                        forma_pagamento = NULL, valor_baixa = NULL
                  WHERE id = ?'
            )->execute([$id]);

            $this->pdo->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Cancela conta aberta (lançada por engano, renegociada etc.). */
    public function cancelarConta(int $id): ?string
    {
        $stmt = $this->pdo->prepare(
            'UPDATE contas SET status = \'cancelada\' WHERE id = ? AND status = \'aberta\''
        );
        $stmt->execute([$id]);
        return $stmt->rowCount() === 0
            ? 'Só conta aberta pode ser cancelada.'
            : null;
    }
}
