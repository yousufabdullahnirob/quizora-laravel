<?php

namespace App\Services\Ai\Questions;

/**
 * What a teacher asked for. At least one of the topic and the material is filled in.
 */
final readonly class GenerationRequest
{
    /**
     * @param  string  $topic  The teacher's topic or instructions
     * @param  string  $material  Text taken from the teacher's slides
     * @param  list<string>  $types  Allowed question types, keys of Question::TYPES
     */
    public function __construct(
        public string $topic,
        public string $material,
        public int $count,
        public array $types,
    ) {}
}
