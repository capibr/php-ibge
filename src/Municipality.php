<?php

declare(strict_types=1);

namespace Capibr\Ibge;

/**
 * Um município da Divisão Territorial Brasileira do IBGE.
 *
 * Espelha o formato `Municipality` do TypeScript, para paridade.
 *
 * @api
 */
final readonly class Municipality
{
    /**
     * @param int $code O código IBGE de sete dígitos: os dois da UF, cinco do município e o
     *                  verificador.
     * @param string $name O nome, como o IBGE o escreve, por exemplo "Alta Floresta D'Oeste".
     * @param string $uf A sigla da UF, por exemplo 'RO'.
     * @param int $intermediateRegionCode O código de quatro dígitos da região geográfica
     *                                    intermediária.
     * @param string $intermediateRegionName O nome da região geográfica intermediária.
     * @param int $immediateRegionCode O código de seis dígitos da região geográfica imediata.
     * @param string $immediateRegionName O nome da região geográfica imediata.
     */
    public function __construct(
        public int $code,
        public string $name,
        public string $uf,
        public int $intermediateRegionCode,
        public string $intermediateRegionName,
        public int $immediateRegionCode,
        public string $immediateRegionName,
    ) {
    }

    /**
     * Os campos como dados simples, com as chaves do TypeScript.
     *
     * @return array{
     *     code: int,
     *     name: string,
     *     uf: string,
     *     intermediateRegionCode: int,
     *     intermediateRegionName: string,
     *     immediateRegionCode: int,
     *     immediateRegionName: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'uf' => $this->uf,
            'intermediateRegionCode' => $this->intermediateRegionCode,
            'intermediateRegionName' => $this->intermediateRegionName,
            'immediateRegionCode' => $this->immediateRegionCode,
            'immediateRegionName' => $this->immediateRegionName,
        ];
    }
}
