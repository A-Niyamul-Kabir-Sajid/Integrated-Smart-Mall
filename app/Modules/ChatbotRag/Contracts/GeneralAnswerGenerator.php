<?php

namespace App\Modules\ChatbotRag\Contracts;

use App\Modules\ChatbotRag\DTOs\GeneratedAnswerData;
use App\Modules\MallShopDirectory\Models\Mall;

/**
 * Answers purely general-knowledge or everyday non-mall questions when a public visitor's question
 * is outside the mall's own documents and tools, and a model driver is configured.
 */
interface GeneralAnswerGenerator
{
    public function answerGeneral(string $question, string $language, Mall $mall): ?GeneratedAnswerData;
}
