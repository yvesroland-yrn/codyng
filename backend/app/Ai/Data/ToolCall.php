<?php

namespace App\Ai\Data;

/** Appel d'outil demandé par le modèle, indépendant du fournisseur. */
final class ToolCall
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $input,
    ) {}

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'input' => $this->input];
    }
}
