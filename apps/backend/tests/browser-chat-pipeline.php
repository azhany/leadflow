<?php

use App\Models\CustomerSession;
use App\Models\InboundEvent;
use App\Models\User;
use App\Services\ActionCommitService;
use App\Services\ActionProposal;
use App\Services\Messaging\SimulatedDeliveryDispatcher;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.default') !== 'sqlite') {
    throw new RuntimeException('Browser fixture requires a test SQLite database.');
}

[$eventId, $mode] = array_slice($argv, 1);

if ($mode === 'setup-admin') {
    $email = getenv('DEMO_ADMIN_EMAIL');
    $password = getenv('DEMO_ADMIN_PASSWORD');
    if (! $email || ! $password) {
        throw new RuntimeException('Set the synthetic browser administrator credentials.');
    }

    User::create(['email' => $email, 'password' => $password, 'name' => 'Browser Test Admin', 'role' => 'admin']);

    return;
}

if ($mode !== 'dispatch') {
    $event = InboundEvent::query()->where('channel', CustomerSession::CHANNEL)->findOrFail($eventId);
    $actions = $app->make(ActionCommitService::class);
    if ($mode === 'failure') {
        $actions->commitProposal($event, new ActionProposal(action: ActionProposal::CREATE_HANDOFF, reason: 'AI_PROVIDER_FAILURE'));
    } else {
        $actions->process($event);
    }
}

$app->make(SimulatedDeliveryDispatcher::class)->dispatchBatch();
