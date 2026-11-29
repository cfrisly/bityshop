<?php

namespace App\Exceptions;

/** Un cupón o promoción llegó a su tope de usos */
class CuponAgotado extends \RuntimeException
{
    public function __construct(string $mensaje, public ?string $codigo)
    {
        parent::__construct($mensaje);
    }
}
