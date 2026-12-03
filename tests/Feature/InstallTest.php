<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Rehla\Http\Middleware\RecordActivity;

function dropRehlaTables(): void
{
    foreach (['rehla_automation_rules', 'rehla_consents', 'rehla_follow_ups', 'rehla_templates', 'rehla_activity', 'rehla_step_progress'] as $table) {
        Schema::dropIfExists($table);
    }

    DB::table('migrations')->where('migration', 'like', '%rehla%')->delete();
}

it('creates the tables with rehla:install and can run again', function () {
    dropRehlaTables();
    expect(Schema::hasTable('rehla_follow_ups'))->toBeFalse();

    $this->artisan('rehla:install')->assertSuccessful();

    expect(Schema::hasTable('rehla_step_progress'))->toBeTrue()
        ->and(Schema::hasTable('rehla_activity'))->toBeTrue()
        ->and(Schema::hasTable('rehla_templates'))->toBeTrue()
        ->and(Schema::hasTable('rehla_follow_ups'))->toBeTrue()
        ->and(Schema::hasColumn('rehla_follow_ups', 'status'))->toBeTrue();

    $this->artisan('rehla:install')->assertSuccessful();
});

it('shows a clear message instead of crashing when the tables are missing', function () {
    $this->allowPanel();
    dropRehlaTables();

    $this->get('/rehla')->assertStatus(503);
});

it('never breaks the host request when tracking fails', function () {
    $user = $this->makeUser();
    Schema::dropIfExists('rehla_activity');

    $request = Request::create('/');
    $request->setUserResolver(static fn () => $user);

    $response = app(RecordActivity::class)->handle($request, static fn () => response('ok'));

    expect($response->getStatusCode())->toBe(200);
});
