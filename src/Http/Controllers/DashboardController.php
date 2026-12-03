<?php

declare(strict_types=1);

namespace Rihla\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use Rihla\Exceptions\ConfigurationException;
use Rihla\Models\RihlaActivity;
use Rihla\Models\RihlaFollowUp;
use Rihla\Models\RihlaTemplate;
use Rihla\Services\JourneyRegistry;
use Rihla\Services\ProgressQuery;
use Rihla\Services\TemplateSuggester;
use Rihla\Services\WhatsAppLink;

final class DashboardController
{
    public function __invoke(
        Request $request,
        JourneyRegistry $journeys,
        ProgressQuery $progress,
        TemplateSuggester $suggester,
    ): View {
        $validated = $request->validate([
            'journey' => ['nullable', 'string', 'max:100'],
            'absent_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);

        $journey = $validated['journey'] ?? $journeys->defaultKey();

        if (! is_string($journey) || ! $journeys->exists($journey)) {
            abort(404);
        }

        $days = isset($validated['absent_days']) ? (int) $validated['absent_days'] : 0;

        /** @var class-string<Model> $userModel */
        $userModel = (string) config('rihla.user_model', 'App\\Models\\User');

        if (! class_exists($userModel) || ! is_subclass_of($userModel, Model::class)) {
            throw ConfigurationException::userModelMissing($userModel);
        }

        $userInstance = new $userModel;
        $table = $userInstance->getTable();
        $keyName = $userInstance->getKeyName();

        /** @var Builder<Model> $query */
        $query = $userModel::query()->select($table.'.*');

        if ($days > 0) {
            $cutoff = now()->subDays($days);
            $morphClass = $userInstance->getMorphClass();

            $query->leftJoin('rihla_activity', static function ($join) use ($morphClass, $table, $keyName): void {
                $join->on('rihla_activity.trackable_id', '=', $table.'.'.$keyName)
                    ->where('rihla_activity.trackable_type', '=', $morphClass);
            });

            $query->where(static function ($outer) use ($cutoff, $table): void {
                $outer->where('rihla_activity.last_seen_at', '<=', $cutoff)
                    ->orWhere(static function ($inner) use ($cutoff, $table): void {
                        $inner->whereNull('rihla_activity.last_seen_at')
                            ->where($table.'.created_at', '<=', $cutoff);
                    });
            });
        }

        $users = $query->orderBy($table.'.'.$keyName)->paginate(25)->withQueryString();

        $summaries = $progress->summarizeMany($users->items(), $journey);

        $templates = RihlaTemplate::query()
            ->where(static function ($q) use ($journey): void {
                $q->whereNull('journey')->orWhere('journey', $journey);
            })
            ->orderBy('title')
            ->get();

        $nameAttribute = (string) config('rihla.name_attribute', 'name');
        $phoneAttribute = (string) config('rihla.phone_attribute', 'phone');
        $countryCode = config('rihla.whatsapp.default_country_code');
        $countryCode = is_string($countryCode) ? $countryCode : null;

        /** @var array<string, string> $userColumns */
        $userColumns = (array) config('rihla.user_columns', []);

        $ids = array_map(static fn (Model $user): mixed => $user->getKey(), $users->items());

        $lastSeen = RihlaActivity::query()
            ->where('trackable_type', $userInstance->getMorphClass())
            ->whereIn('trackable_id', $ids)
            ->pluck('last_seen_at', 'trackable_id');

        $lastFollowUps = RihlaFollowUp::query()
            ->where('trackable_type', $userInstance->getMorphClass())
            ->whereIn('trackable_id', $ids)
            ->selectRaw('trackable_id, MAX(created_at) as last_at')
            ->groupBy('trackable_id')
            ->get()
            ->mapWithKeys(static fn (RihlaFollowUp $row): array => [
                $row->trackable_id => Carbon::parse($row->getAttribute('last_at')),
            ])
            ->all();

        $suggestions = [];
        $phones = [];

        foreach ($users->items() as $userItem) {
            $key = $userItem->getKey();
            $suggestions[$key] = $suggester->suggest($summaries[$key], $journey, $templates)?->getKey();

            $phone = $userItem->getAttribute($phoneAttribute);
            $phones[$key] = WhatsAppLink::normalizeNumber(is_string($phone) || is_int($phone) ? (string) $phone : null, $countryCode);
        }

        return view('rihla::dashboard', [
            'journeys' => $journeys,
            'journey' => $journey,
            'steps' => $journeys->steps($journey),
            'days' => $days,
            'users' => $users,
            'summaries' => $summaries,
            'templates' => $templates,
            'suggestions' => $suggestions,
            'phones' => $phones,
            'lastSeen' => $lastSeen,
            'lastFollowUps' => $lastFollowUps,
            'warnWithinHours' => max(0, (int) config('rihla.follow_up.warn_within_hours', 24)),
            'nameAttribute' => $nameAttribute,
            'userColumns' => $userColumns,
        ]);
    }
}
