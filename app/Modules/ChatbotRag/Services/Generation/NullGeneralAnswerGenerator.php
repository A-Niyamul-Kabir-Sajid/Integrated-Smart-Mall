<?php

namespace App\Modules\ChatbotRag\Services\Generation;

use App\Modules\ChatbotRag\Contracts\GeneralAnswerGenerator;
use App\Modules\ChatbotRag\DTOs\GeneratedAnswerData;
use App\Modules\MallShopDirectory\Models\Mall;

/**
 * Used when no model driver is configured (template mode or missing API key): never invents
 * outside knowledge.
 */
class NullGeneralAnswerGenerator implements GeneralAnswerGenerator
{
    public function answerGeneral(string $question, string $language, Mall $mall): ?GeneratedAnswerData
    {
        return null;
    }
}
