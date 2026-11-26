<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Lightweight, tool-free agent used exclusively for casual 3D-workplace
 * chitchat between bots. Isolated from BotAgent so it never mounts tools,
 * never reads student/user data, and runs on its own chitchat provider pool.
 */
class BotChitchatAgent implements Agent
{
    use Promptable;

    public function __construct(
        public string $chitchatInstructions,
        public string $providerName,
        public string $modelName,
    ) {}

    public function instructions(): Stringable|string
    {
        return $this->chitchatInstructions;
    }

    public function provider(): ?string
    {
        return $this->providerName;
    }

    public function model(): ?string
    {
        return $this->modelName;
    }
}
