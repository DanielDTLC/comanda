<?php

namespace App\Support;

/** Cuenta consultas y tiempo de base de datos de la peticion en curso. */
class QueryStats
{
    public int $count = 0;

    public float $ms = 0;
}
