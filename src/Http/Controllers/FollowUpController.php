<?php

declare(strict_types=1);

namespace Rihla\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Rihla\Exceptions\ConfigurationException;
use Rihla\Models\RihlaFollowUp;
use Rihla\Models\RihlaTemplate;
use Rihla\Services\JourneyRegistry;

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
            'template_id' => ['nullable', 'integer', 'exists:rihla_templates,id'],
            'journey' => ['nullable', 'string', 'max:100'],
            'step' => ['nullable', 'string', 'max:100'],
        ]);

        $user = $this->findUser((int) $data['user_id']);

        if ($user === null) {
            throw ValidationException::withMessages(['user_id' => __('rihla::rihla.validation.unknown_user')]);
        }

        $journey = isset($data['journey']) && $data['journey'] !== '' ? $data['journey'] : null;
        $step = isset($data['step']) && $data['step'] !== '' ? $data['step'] : null;

        if ($journey !== null && ! $journeys->exists($journey)) {
            throw ValidationException::withMessages(['journey' => __('rihla::rihla.validation.unknown_journey')]);
        }

        if ($step !== null) {
            if ($journey === null) {
                throw ValidationException::withMessages(['step' => __('rihla::rihla.validation.step_needs_journey')]);
            }

            if (! $journeys->hasStep($journey, $step)) {
                throw ValidationException::withMessages(['step' => __('rihla::rihla.validation.unknown_step')]);
            }
        }

        $template = isset($data['template_id']) ? RihlaTemplate::query()->find($data['template_id']) : null;

        $sender = $request->user();
        $nameAttribute = (string) config('rihla.name_attribute', 'name');
        $senderName = null;

        if ($sender instanceof Model) {
            $name = $sender->getAttribute($nameAttribute);
            $senderName = is_string($name) ? $name : null;
        }

        $followUp = RihlaFollowUp::query()->create([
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
        ]);

        return response()->json(['ok' => true, 'id' => $followUp->getKey()]);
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

        $followUps = RihlaFollowUp::query()
            ->whereMorphedTo('trackable', $user)
            ->latest('created_at')
            ->latest('id')
            ->limit(50)
            ->get();

        return response()->json([
            'items' => $followUps->map(static fn (RihlaFollowUp $followUp): array => [
                'id' => $followUp->getKey(),
                'message' => $followUp->message,
                'template_title' => $followUp->template_title,
                'journey' => $followUp->journey,
                'step' => $followUp->step,
                'sender_name' => $followUp->sender_name,
                'channel' => $followUp->channel,
                'at' => $followUp->created_at->toIso8601String(),
                'ago' => $followUp->created_at->diffForHumans(),
            ])->values()->all(),
        ]);
    }

    private function findUser(int $id): ?Model
    {
        /** @var class-string<Model> $userModel */
        $userModel = (string) config('rihla.user_model', 'App\\Models\\User');

        if (! class_exists($userModel) || ! is_subclass_of($userModel, Model::class)) {
            throw ConfigurationException::userModelMissing($userModel);
        }

        /** @var Model|null */
        return $userModel::query()->find($id);
    }
}
