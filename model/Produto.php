<?php

class Produto {
    private $idProduto;
    private $idCategoria;
    private $nomeProduto;
    private $precoBase;
    private $cicloRecompraDias;
    private $ativo;

    // Dados complementares vindos da tabela 'estoques' / view 'vw_estoque_atual'
    private $quantidadeEstoque;
    private $estoqueMinimo;
    private $localizacao;

    public function __construct(
        string $nomeProduto,
        int $idCategoria,
        float $precoBase,
        int $quantidadeEstoque = 0,
        ?int $cicloRecompraDias = null,
        bool $ativo = true,
        ?int $idProduto = null,
        int $estoqueMinimo = 5,
        string $localizacao = 'Depósito Principal'
    ) {
        $this->idProduto = $idProduto;
        $this->idCategoria = $idCategoria;
        $this->nomeProduto = $nomeProduto;
        $this->precoBase = $precoBase;
        $this->quantidadeEstoque = $quantidadeEstoque;
        $this->cicloRecompraDias = $cicloRecompraDias;
        $this->ativo = $ativo;
        $this->estoqueMinimo = $estoqueMinimo;
        $this->localizacao = $localizacao;
    }

    // --- Getters ---
    public function getIdProduto(): ?int { return $this->idProduto; }
    public function getIdCategoria(): int { return $this->idCategoria; }
    public function getNomeProduto(): string { return $this->nomeProduto; }
    public function getPrecoBase(): float { return $this->precoBase; }
    public function getCicloRecompraDias(): ?int { return $this->cicloRecompraDias; }
    public function isAtivo(): bool { return $this->ativo; }
    public function getQuantidadeEstoque(): int { return $this->quantidadeEstoque; }
    public function getEstoqueMinimo(): int { return $this->estoqueMinimo; }
    public function getLocalizacao(): string { return $this->localizacao; }

    // --- Setters ---
    public function setIdProduto(?int $idProduto): void { $this->idProduto = $idProduto; }
    public function setIdCategoria(int $idCategoria): void { $this->idCategoria = $idCategoria; }
    public function setNomeProduto(string $nomeProduto): void { $this->nomeProduto = $nomeProduto; }
    public function setPrecoBase(float $precoBase): void { $this->precoBase = $precoBase; }
    public function setCicloRecompraDias(?int $cicloRecompraDias): void { $this->cicloRecompraDias = $cicloRecompraDias; }
    public function setAtivo(bool $ativo): void { $this->ativo = $ativo; }
    public function setQuantidadeEstoque(int $quantidadeEstoque): void { $this->quantidadeEstoque = $quantidadeEstoque; }
    public function setEstoqueMinimo(int $estoqueMinimo): void { $this->estoqueMinimo = $estoqueMinimo; }
    public function setLocalizacao(string $localizacao): void { $this->localizacao = $localizacao; }
}