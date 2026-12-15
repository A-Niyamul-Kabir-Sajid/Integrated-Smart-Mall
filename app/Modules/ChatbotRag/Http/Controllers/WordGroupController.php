<?php

namespace App\Modules\ChatbotRag\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ChatbotRag\Http\Requests\WordGroupRequest;
use App\Modules\ChatbotRag\Models\WordGroup;
use App\Modules\ChatbotRag\Services\Knowledge\WordGroupService;
use App\Modules\MallShopDirectory\Models\Mall;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The words that mean the same in one mall, which the assistant uses when it searches its knowledge.
 * Routes require administer-mall for the mall in the URL; a group of another mall is not found
 * through it.
 */
class WordGroupController extends Controller
{
    public function __construct(private WordGroupService $groups) {}

    public function index(Request $request, Mall $mall): View
    {
        return view('mall-admin.knowledge.words', [
            'mall' => $mall,
            'groups' => $this->groups->listForMall($request->user(), $mall),
            'maxGroups' => WordGroupService::MAX_GROUPS,
        ]);
    }

    public function store(WordGroupRequest $request, Mall $mall): RedirectResponse
    {
        $group = $this->groups->create($request->user(), $mall, $request->line());

        return redirect()->route('assistant.admin.knowledge.words.index', $mall)
            ->with('status', __('Saved: :words. The assistant treats these as the same from the next question.', ['words' => implode(', ', $group->words)]));
    }

    public function update(WordGroupRequest $request, Mall $mall, WordGroup $wordGroup): RedirectResponse
    {
        $group = $this->groups->update($request->user(), $wordGroup, $request->line());

        return redirect()->route('assistant.admin.knowledge.words.index', $mall)
            ->with('status', __('Saved: :words.', ['words' => implode(', ', $group->words)]));
    }

    public function destroy(Request $request, Mall $mall, WordGroup $wordGroup): RedirectResponse
    {
        $this->groups->delete($request->user(), $wordGroup);

        return redirect()->route('assistant.admin.knowledge.words.index', $mall)
            ->with('status', __('Removed: :words.', ['words' => implode(', ', $wordGroup->words)]));
    }
}
