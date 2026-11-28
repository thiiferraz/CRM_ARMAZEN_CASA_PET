<?php

require_once __DIR__ . '/../config/Conexao.php';
require_once __DIR__ . '/../model/Cliente.php';

class ClienteDAO {
    private PDO $db;

    public function __construct() {
        $this->db = Conexao::getConexao();
    }

    // ==========================================
    // CREATE: Insere em 'clientes' + 'pontos_fidelidade'
    // ==========================================
    public function inserir(Cliente $cliente, ?string $dataCadastro = null): int {
        try {
            $this->db->beginTransaction();

            $sqlCliente = 'INSERT INTO clientes (
                                id_perfil,
                                nome,
                                cpf_cnpj,
                                email,
                                telefone,
                                endereco,
                                data_cadastro
                            ) VALUES (
                                :id_perfil,
                                :nome,
                                :cpf_cnpj,
                                :email,
                                :telefone,
                                :endereco,
                                :data_cadastro
                            )';

            $stmt = $this->db->prepare($sqlCliente);
            $data = $dataCadastro ?? date('Y-m-d');

            $stmt->bindValue(':id_perfil', $cliente->getPerfilId(), PDO::PARAM_INT);
            $stmt->bindValue(':nome', $cliente->getNome(), PDO::PARAM_STR);
            $stmt->bindValue(':cpf_cnpj', $cliente->getCpfCnpj(), PDO::PARAM_STR);
            $stmt->bindValue(':email', $cliente->getEmail(), PDO::PARAM_STR);
            $stmt->bindValue(':telefone', $cliente->getTelefone(), PDO::PARAM_STR);
            $stmt->bindValue(':endereco', $cliente->getEndereco(), PDO::PARAM_STR);
            $stmt->bindValue(':data_cadastro', $data, PDO::PARAM_STR);
            $stmt->execute();

            $novoId = (int) $this->db->lastInsertId();

            // Garante a carteira inicial de fidelidade (1:1 com clientes)
            $sqlPontos = 'INSERT INTO pontos_fidelidade (id_cliente, saldo_pontos)
                          VALUES (:id_cliente, 0)
                          ON DUPLICATE KEY UPDATE id_cliente = id_cliente';
            $stmtPontos = $this->db->prepare($sqlPontos);
            $stmtPontos->bindValue(':id_cliente', $novoId, PDO::PARAM_INT);
            $stmtPontos->execute();

            $this->db->commit();
            return $novoId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw new RuntimeException('Erro ao inserir cliente: ' . $e->getMessage(), 0, $e);
        }
    }

    // ==========================================
    // READ: Listar todos ou buscar por ID / CPF
    // ==========================================
    public function listarTodos(): array {
        $sql = 'SELECT
                    id_cliente,
                    id_perfil,
                    nome,
                    cpf_cnpj,
                    email,
                    telefone,
                    endereco,
                    data_cadastro
                FROM clientes
                ORDER BY nome ASC';

        $stmt = $this->db->query($sql);
        $clientes = [];

        while ($row = $stmt->fetch()) {
            $clientes[] = $this->mapearLinha($row);
        }

        return $clientes;
    }

    public function buscarPorId(int $idCliente): ?Cliente {
        $sql = 'SELECT
                    id_cliente,
                    id_perfil,
                    nome,
                    cpf_cnpj,
                    email,
                    telefone,
                    endereco,
                    data_cadastro
                FROM clientes
                WHERE id_cliente = :id_cliente
                LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id_cliente', $idCliente, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row ? $this->mapearLinha($row) : null;
    }

    public function buscarPorCpf(string $cpfCnpj): ?Cliente {
        $sql = 'SELECT
                    id_cliente,
                    id_perfil,
                    nome,
                    cpf_cnpj,
                    email,
                    telefone,
                    endereco,
                    data_cadastro
                FROM clientes
                WHERE cpf_cnpj = :cpf_cnpj
                LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':cpf_cnpj', trim($cpfCnpj), PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch();
        return $row ? $this->mapearLinha($row) : null;
    }

    // ==========================================
    // UPDATE: Atualiza dados cadastrais do cliente
    // ==========================================
    public function atualizar(int $idCliente, Cliente $cliente): bool {
        $sql = 'UPDATE clientes
                SET id_perfil = :id_perfil,
                    nome = :nome,
                    cpf_cnpj = :cpf_cnpj,
                    email = :email,
                    telefone = :telefone,
                    endereco = :endereco
                WHERE id_cliente = :id_cliente';

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':id_perfil', $cliente->getPerfilId(), PDO::PARAM_INT);
        $stmt->bindValue(':nome', $cliente->getNome(), PDO::PARAM_STR);
        $stmt->bindValue(':cpf_cnpj', $cliente->getCpfCnpj(), PDO::PARAM_STR);
        $stmt->bindValue(':email', $cliente->getEmail(), PDO::PARAM_STR);
        $stmt->bindValue(':telefone', $cliente->getTelefone(), PDO::PARAM_STR);
        $stmt->bindValue(':endereco', $cliente->getEndereco(), PDO::PARAM_STR);
        $stmt->bindValue(':id_cliente', $idCliente, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() > 0;
    }

    // ==========================================
    // DELETE: Remove cliente (se não houver vendas vinculadas)
    // ==========================================
    public function excluir(int $idCliente): bool {
        try {
            $sql = 'DELETE FROM clientes WHERE id_cliente = :id_cliente';
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':id_cliente', $idCliente, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            // Na FK vendas -> clientes usamos ON DELETE RESTRICT para proteger o histórico
            if ($e->getCode() === '23000') {
                throw new RuntimeException(
                    'Não é possível excluir o cliente pois existem vendas ou registros vinculados a ele.',
                    0,
                    $e
                );
            }
            throw new RuntimeException('Erro ao excluir cliente: ' . $e->getMessage(), 0, $e);
        }
    }

    private function mapearLinha(array $row): Cliente {
        return new Cliente(
            nome: (string) $row['nome'],
            email: (string) $row['email'],
            telefone: (string) $row['telefone'],
            cpfCnpj: (string) $row['cpf_cnpj'],
            endereco: (string) ($row['endereco'] ?? ''),
            perfilId: (int) $row['id_perfil'],
            id: (int) $row['id_cliente']
        );
    }
}