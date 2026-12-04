<?php

declare(strict_types=1);

namespace Stepwise\Services;

use Illuminate\Database\Eloquent\Collection;
use Stepwise\Data\UserProgress;
use Stepwise\Enums\TemplateType;
use Stepwise\Models\StepwiseTemplate;

/**
 * Picks the default message for the WhatsApp modal. The admin can always
 * override the pick; this only decides what is pre-selected.
 *
 * - The user has a step they started but never finished: pre-select that
 *   step's "encourage to continue" template.
 * - Otherwise: pre-select the "encourage to start" template of the next
 *   step they never started, in journey order.
 * - No matching template: nothing is pre-selected.
 */
final class TemplateSuggester
{
    /**
     * @param  Collection<int, StepwiseTemplate>  $templates  Preloaded templates for the journey (plus general ones).
     */
    public function suggest(UserProgress $summary, string $journey, Collection $templates): ?StepwiseTemplate
    {
        $inProgress = $summary->startedSteps[0] ?? null;

        if ($inProgress !== null) {
            return $this->pick($templates, $journey, $inProgress, TemplateType::EncourageContinue);
        }

        $next = $summary->nextNotStartedStep();

        if ($next !== null) {
            return $this->pick($templates, $journey, $next, TemplateType::EncourageStart);
        }

        return null;
    }

    /**
     * @param  Collection<int, StepwiseTemplate>  $templates
     */
    private function pick(Collection $templates, string $journey, string $step, TemplateType $type): ?StepwiseTemplate
    {
        /** @var StepwiseTemplate|null */
        return $templates
            ->filter(static fn (StepwiseTemplate $template): bool => $template->journey === $journey
                && $template->step === $step
                && $template->type === $type)
            ->sortByDesc('updated_at')
            ->first();
    }
}
