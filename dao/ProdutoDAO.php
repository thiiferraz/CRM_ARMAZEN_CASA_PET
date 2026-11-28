<?php

require_once __DIR__ . '/../config/Conexao.php';
require_once __DIR__ . '/../model/Produto.php';

class ProdutoDAO {
    private PDO $db;

    public function __construct() {
        $this->db = Conexao::getConexao();
    }

    // ==========================================
    // CREATE: Insere em 'produtos' + 'estoques'
    // ==========================================
    public function inserir(Produto $produto): int {
        try {
            $this->db->beginTransaction();

            $sqlProduto = 'INSERT INTO produtos (
                                id_categoria,
                                nome_produto,
                                preco_base,
                                ciclo_recompra_dias,
                                ativo
                            ) VALUES (
                                :id_categoria,
                                :nome_produto,
                                :preco_base,
                                :ciclo_recompra_dias,
                                :ativo
                            )';

            $stmtProduto = $this->db->prepare($sqlProduto);
            $ciclo = $produto->getCicloRecompraDias();
            $ativoInt = $produto->isAtivo() ? 1 : 0;

            $stmtProduto->bindValue(':id_categoria', $produto->getIdCategoria(), PDO::PARAM_INT);
            $stmtProduto->bindValue(':nome_produto', $produto->getNomeProduto(), PDO::PARAM_STR);
            $stmtProduto->bindValue(':preco_base', (string) $produto->getPrecoBase(), PDO::PARAM_STR);
            $stmtProduto->bindValue(':ciclo_recompra_dias', $ciclo, $ciclo === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtProduto->bindValue(':ativo', $ativoInt, PDO::PARAM_INT);
            $stmtProduto->execute();

            $novoId = (int) $this->db->lastInsertId();

            $sqlEstoque = 'INSERT INTO estoques (
                                id_produto,
                                quantidade,
                                estoque_minimo,
                                localizacao
                            ) VALUES (
                                :id_produto,
                                :quantidade,
                                :estoque_minimo,
                                :localizacao
                            )';

            $stmtEstoque = $this->db->prepare($sqlEstoque);
            $stmtEstoque->bindValue(':id_produto', $novoId, PDO::PARAM_INT);
            $stmtEstoque->bindValue(':quantidade', $produto->getQuantidadeEstoque(), PDO::PARAM_INT);
            $stmtEstoque->bindValue(':estoque_minimo', $produto->getEstoqueMinimo(), PDO::PARAM_INT);
            $stmtEstoque->bindValue(':localizacao', $produto->getLocalizacao(), PDO::PARAM_STR);
            $stmtEstoque->execute();

            $this->db->commit();
            $produto->setIdProduto($novoId);

            return $novoId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw new RuntimeException('Erro ao inserir produto: ' . $e->getMessage(), 0, $e);
        }
    }

    // ==========================================
    // READ: Lista produtos ativos via 'vw_estoque_atual'
    // ==========================================
    public function listarAtivos(): array {
        $sql = 'SELECT
                    id_produto,
                    nome_produto,
                    preco_base,
                    saldo_atual,
                    estoque_minimo,
                    localizacao,
                    ativo
                FROM vw_estoque_atual
                WHERE ativo = 1
                ORDER BY id_produto ASC';

        $stmt = $this->db->query($sql);
        $produtos = [];

        while ($row = $stmt->fetch()) {
            $produtos[] = $this->mapearLinha($row);
        }

        return $produtos;
    }

    public function buscarPorId(int $idProduto): ?Produto {
        $sql = 'SELECT
                    id_produto,
                    nome_produto,
                    preco_base,
                    saldo_atual,
                    estoque_minimo,
                    localizacao,
                    ativo
                FROM vw_estoque_atual
                WHERE id_produto = :id_produto
                LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id_produto', $idProduto, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row ? $this->mapearLinha($row) : null;
    }

    // ==========================================
    // UPDATE: Atualiza 'produtos' e 'estoques'
    // ==========================================
    public function atualizar(Produto $produto): bool {
        if ($produto->getIdProduto() === null) {
            throw new InvalidArgumentException('ID do produto é obrigatório para atualizar.');
        }

        try {
            $this->db->beginTransaction();

            $sqlProduto = 'UPDATE produtos
                           SET id_categoria = :id_categoria,
                               nome_produto = :nome_produto,
                               preco_base = :preco_base,
                               ciclo_recompra_dias = :ciclo_recompra_dias,
                               ativo = :ativo
                           WHERE id_produto = :id_produto';

            $stmtProduto = $this->db->prepare($sqlProduto);
            $ciclo = $produto->getCicloRecompraDias();
            $ativoInt = $produto->isAtivo() ? 1 : 0;

            $stmtProduto->bindValue(':id_categoria', $produto->getIdCategoria(), PDO::PARAM_INT);
            $stmtProduto->bindValue(':nome_produto', $produto->getNomeProduto(), PDO::PARAM_STR);
            $stmtProduto->bindValue(':preco_base', (string) $produto->getPrecoBase(), PDO::PARAM_STR);
            $stmtProduto->bindValue(':ciclo_recompra_dias', $ciclo, $ciclo === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
            $stmtProduto->bindValue(':ativo', $ativoInt, PDO::PARAM_INT);
            $stmtProduto->bindValue(':id_produto', $produto->getIdProduto(), PDO::PARAM_INT);
            $stmtProduto->execute();

            $sqlEstoque = 'UPDATE estoques
                           SET quantidade = :quantidade,
                               estoque_minimo = :estoque_minimo,
                               localizacao = :localizacao
                           WHERE id_produto = :id_produto';

            $stmtEstoque = $this->db->prepare($sqlEstoque);
            $stmtEstoque->bindValue(':quantidade', $produto->getQuantidadeEstoque(), PDO::PARAM_INT);
            $stmtEstoque->bindValue(':estoque_minimo', $produto->getEstoqueMinimo(), PDO::PARAM_INT);
            $stmtEstoque->bindValue(':localizacao', $produto->getLocalizacao(), PDO::PARAM_STR);
            $stmtEstoque->bindValue(':id_produto', $produto->getIdProduto(), PDO::PARAM_INT);
            $stmtEstoque->execute();

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw new RuntimeException('Erro ao atualizar produto: ' . $e->getMessage(), 0, $e);
        }
    }

    // ==========================================
    // DELETE (Exclusão Lógica): ativo = FALSE
    // ==========================================
    public function desativar(int $idProduto): bool {
        $sql = 'UPDATE produtos
                SET ativo = FALSE
                WHERE id_produto = :id_produto';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id_produto', $idProduto, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    private function mapearLinha(array $row): Produto {
        return new Produto(
            nomeProduto: (string) $row['nome_produto'],
            idCategoria: 1, // Ajustado quando buscado com categoria específica ou via tabela base
            precoBase: (float) $row['preco_base'],
            quantidadeEstoque: (int) $row['saldo_atual'],
            cicloRecompraDias: null,
            ativo: (bool) $row['ativo'],
            idProduto: (int) $row['id_produto'],
            estoqueMinimo: (int) $row['estoque_minimo'],
            localizacao: (string) $row['localizacao']
        );
    }
}