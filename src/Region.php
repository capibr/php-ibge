<?php

declare(strict_types=1);

namespace Capibr\Ibge;

/**
 * As cinco grandes regiões do Brasil; o valor de cada caso é o nome que o IBGE usa.
 *
 * @api
 */
enum Region: string
{
    case North = 'Norte';
    case Northeast = 'Nordeste';
    case Southeast = 'Sudeste';
    case South = 'Sul';
    case CenterWest = 'Centro-Oeste';
}
