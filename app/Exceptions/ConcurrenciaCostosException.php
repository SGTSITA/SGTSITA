<?php

namespace App\Exceptions;

use RuntimeException;

class ConcurrenciaCostosException extends RuntimeException
{
    public function __construct(
        string $message,
        protected array $conflictos = [],
        protected string $titulo = 'Conflicto de concurrencia detectado'
    ) {
        parent::__construct($message, 409);
    }

    public function getConflictos(): array
    {
        return $this->conflictos;
    }

    public function getTitulo(): string
    {
        return $this->titulo;
    }
}
