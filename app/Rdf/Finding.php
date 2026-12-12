<?php

namespace App\Rdf;

final readonly class Finding
{
    public function __construct(
        public string $slug,
        public string $field,
        public string $level,
        public string $message,
    ) {}

    public function __toString(): string
    {
        return "[{$this->level}] {$this->slug} · {$this->field}: {$this->message}";
    }
}
