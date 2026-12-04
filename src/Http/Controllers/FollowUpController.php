<?php

declare(strict_types=1);

namespace Stepwise\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Stepwise\Exceptions\ConfigurationException;
use Stepwise\Models\StepwiseFollowUp;
use Stepwise\Models\StepwiseTemplate;
use Stepwise\Services\ConsentManager;
use Stepwise\Services\JourneyRegistry;

final class FollowUpController
{
    /**
     * Record a follow-up. The panel calls this when the admin confirms the
     * WhatsApp modal, so no two admins message the same user twice.
     */
    public function store(Request $request, JourneyRegistry $journeys): JsonResponse
    {
        /** @var array{user_id: int, message: string, template_id?: int|null, journey?: string|null, step?: string|null} $data */
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'message' => ['required', 'string', 'max:5000'],
            'template_id' => ['nullable', 'integer', 'exists:stepwise_templates,id'],
            'journey' => ['nullable', 'string', 'max:100'],
            'step' => ['nullable', 'string', 'max:100'],
            'override_opt_out' => ['nullable', 'boolean'],
        ]);

        $user = $this->findUser((int) $data['user_id']);

        if ($user === null) {
            throw ValidationException::withMessages(['user_id' => __('stepwise::stepwise.validation.unknown_user')]);
        }

        if (! $request->boolean('override_opt_out') && app(ConsentManager::class)->isOptedOut($user)) {
            throw ValidationException::withMessages(['user_id' => __('stepwise::stepwise.validation.opted_out')]);
        }

        $journey = isset($data['journey']) && $data['journey'] !== '' ? $data['journey'] : null;
        $step = isset($data['step']) && $data['step'] !== '' ? $data['step'] : null;

        if ($journey !== null && ! $journeys->exists($journey)) {
            throw ValidationException::withMessages(['journey' => __('stepwise::stepwise.validation.unknown_journey')]);
        }

        if ($step !== null) {
            if ($journey === null) {
                throw ValidationException::withMessages(['step' => __('stepwise::stepwise.validation.step_needs_journey')]);
            }

            if (! $journeys->hasStep($journey, $step)) {
                throw ValidationException::withMessages(['step' => __('stepwise::stepwise.validation.unknown_step')]);
            }
        }

        $template = isset($data['template_id']) ? StepwiseTemplate::query()->find($data['template_id']) : null;

        $sender = $request->user();
        $nameAttribute = (string) config('stepwise.name_attribute', 'name');
        $senderName = null;

        if ($sender instanceof Model) {
            $name = $sender->getAttribute($nameAttribute);
            $senderName = is_string($name) ? $name : null;
        }

        $confirmSent = (bool) config('stepwise.follow_up.confirm_sent', true);

        $followUp = StepwiseFollowUp::query()->create([
            'trackable_type' => $user->getMorphClass(),
            'trackable_id' => $user->getKey(),
            'sender_type' => $sender instanceof Model ? $sender->getMorphClass() : null,
            'sender_id' => $sender instanceof Model ? $sender->getKey() : null,
            'sender_name' => $senderName,
            'template_id' => $template?->getKey(),
            'template_title' => $template?->title,
            'journey' => $journey,
            'step' => $step,
            'message' => $data['message'],
            'channel' => 'whatsapp',
            'status' => $confirmSent ? StepwiseFollowUp::STATUS_OPENED : StepwiseFollowUp::STATUS_SENT,
            'sent_at' => $confirmSent ? null : now(),
        ]);

        return response()->json(['ok' => true, 'id' => $followUp->getKey(), 'status' => $followUp->status]);
    }

    /**
     * The admin says what happened after WhatsApp opened: sent (optionally
     * with the text actually sent) or not sent. Only the admin who opened the
     * draft can settle it, and only once.
     */
    public function confirm(Request $request, int $id): JsonResponse
    {
        /** @var array{outcome: string, message?: string|null} $data */
        $data = $request->validate([
            'outcome' => ['required', 'in:sent,not_sent'],
            'message' => ['nullable', 'string', 'max:5000'],
        ]);

        $followUp = StepwiseFollowUp::query()->find($id);

        abort_if($followUp === null, 404);

        $sender = $request->user();

        abort_unless(
            $sender instanceof Model
                && $followUp->sender_id !== null
                && $followUp->sender_type === $sender->getMorphClass()
                && (string) $followUp->sender_id === (string) $sender->getKey(),
            403,
        );

        abort_unless($followUp->status === StepwiseFollowUp::STATUS_OPENED, 409);

        if ($data['outcome'] === 'sent') {
            $message = isset($data['message']) && trim($data['message']) !== '' ? $data['message'] : $followUp->message;
            $followUp->forceFill([
                'status' => StepwiseFollowUp::STATUS_SENT,
                'sent_at' => now(),
                'message' => $message,
            ])->save();
        } else {
            $followUp->forceFill(['status' => StepwiseFollowUp::STATUS_NOT_SENT])->save();
        }

        return response()->json(['ok' => true, 'status' => $followUp->status]);
    }

    /**
     * The follow-up history of one user, newest first, for the (i) popup.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var array{user_id: int} $data */
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
        ]);

        $user = $this->findUser((int) $data['user_id']);

        abort_if($user === null, 404);

        $followUps = StepwiseFollowUp::query()
            ->whereMorphedTo('trackable', $user)
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json([
            'items' => $followUps->map(static fn (StepwiseFollowUp $followUp): array => [
                'id' => $followUp->getKey(),
                'message' => $followUp->message,
                'template_title' => $followUp->template_title,
                'journey' => $followUp->journey,
                'step' => $followUp->step,
                'sender_name' => $followUp->sender_name,
                'channel' => $followUp->channel,
                'status' => $followUp->status,
                'source' => $followUp->source,
                'delivery_status' => $followUp->delivery_status,
                'at' => $followUp->created_at->toIso8601String(),
                'ago' => $followUp->created_at->diffForHumans(),
            ])->values()->all(),
        ]);
    }

    private function findUser(int $id): ?Model
    {
        /** @var class-string<Model> $userModel */
        $userModel = (string) config('stepwise.user_model', 'App\\Models\\User');

        if (! class_exists($userModel) || ! is_subclass_of($userModel, Model::class)) {
            throw ConfigurationException::userModelMissing($userModel);
        }

        /** @var Model|null */
        return $userModel::query()->find($id);
    }
}
