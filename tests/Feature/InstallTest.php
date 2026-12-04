<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Stepwise\Http\Middleware\RecordActivity;

function dropStepwiseTables(): void
{
    foreach (['stepwise_automation_rules', 'stepwise_consents', 'stepwise_follow_ups', 'stepwise_templates', 'stepwise_activity', 'stepwise_step_progress'] as $table) {
        Schema::dropIfExists($table);
    }

    DB::table('migrations')->where('migration', 'like', '%stepwise%')->delete();
}

it('creates the tables with stepwise:install and can run again', function () {
    dropStepwiseTables();
    expect(Schema::hasTable('stepwise_follow_ups'))->toBeFalse();

    $this->artisan('stepwise:install')->assertSuccessful();

    expect(Schema::hasTable('stepwise_step_progress'))->toBeTrue()
        ->and(Schema::hasTable('stepwise_activity'))->toBeTrue()
        ->and(Schema::hasTable('stepwise_templates'))->toBeTrue()
        ->and(Schema::hasTable('stepwise_follow_ups'))->toBeTrue()
        ->and(Schema::hasColumn('stepwise_follow_ups', 'status'))->toBeTrue();

    $this->artisan('stepwise:install')->assertSuccessful();
});

it('shows a clear message instead of crashing when the tables are missing', function () {
    $this->allowPanel();
    dropStepwiseTables();

    $this->get('/stepwise')->assertStatus(503);
});

it('never breaks the host request when tracking fails', function () {
    $user = $this->makeUser();
    Schema::dropIfExists('stepwise_activity');

    $request = Request::create('/');
    $request->setUserResolver(static fn () => $user);

    $response = app(RecordActivity::class)->handle($request, static fn () => response('ok'));

    expect($response->getStatusCode())->toBe(200);
});

it('keeps the data of an install upgraded from the former Rehla package', function () {
    $tables = ['step_progress', 'activity', 'templates', 'follow_ups', 'consents', 'automation_rules'];
    $this->artisan('stepwise:install')->assertSuccessful();
    DB::table('stepwise_templates')->insert(['title' => 'Kept', 'content' => 'c', 'type' => 'encourage_start', 'created_at' => now(), 'updated_at' => now()]);

    // Pretend it is an old Rehla install: old table names, old migration records.
    foreach ($tables as $t) {
        Schema::rename("stepwise_$t", "rehla_$t");
    }
    DB::table('migrations')->where('migration', 'like', '%stepwise%')->delete();
    expect(Schema::hasTable('stepwise_templates'))->toBeFalse();

    $this->artisan('stepwise:install')->assertSuccessful();

    foreach ($tables as $t) {
        expect(Schema::hasTable("stepwise_$t"))->toBeTrue()->and(Schema::hasTable("rehla_$t"))->toBeFalse();
    }
    expect(DB::table('stepwise_templates')->where('title', 'Kept')->exists())->toBeTrue();
});
