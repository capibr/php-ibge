<?php

declare(strict_types=1);

namespace Capibr\Ibge;

/**
 * Uma unidade da federação: um dos 26 estados ou o Distrito Federal.
 *
 * Espelha o formato `StateInfo` do TypeScript, para paridade.
 *
 * @api
 */
final readonly class StateInfo
{
    /**
     * @param int $code O código IBGE de dois dígitos, de 11 (RO) a 53 (DF).
     * @param string $uf A sigla, por exemplo 'MT'.
     * @param string $name O nome, por exemplo 'Mato Grosso'.
     * @param Region $region A grande região, por exemplo Region::CenterWest.
     */
    public function __construct(
        public int $code,
        public string $uf,
        public string $name,
        public Region $region,
    ) {
    }

    /**
     * Os campos como dados simples, com as chaves do TypeScript e a região pelo nome.
     *
     * @return array{code: int, uf: string, name: string, region: string}
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'uf' => $this->uf,
            'name' => $this->name,
            'region' => $this->region->value,
        ];
    }
}
