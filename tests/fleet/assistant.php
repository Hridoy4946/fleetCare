<?php

declare(strict_types=1);

/**
 * Sprint 4 — Read-Only RAG Assistant Verification Suite
 *
 * Verifies:
 *   1. Guest access to POST /assistant/chat is blocked (302 / 401).
 *   2. Validation rejects empty and oversized messages (422).
 *   3. RBAC cross-role leakage prevention (client cannot retrieve fleet_manager/audit/finance chunks;
 *      finance does not receive write/mutation instructions).
 *   4. Retrieval-only fallback works cleanly with citations and no external API key.
 *   5. Assistant drawer renders for authenticated users.
 */

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Bootstrap Laravel
$bootReq = Illuminate\Http\Request::create('/login', 'GET');
$bootRes = $kernel->handle($bootReq);
$kernel->terminate($bootReq, $bootRes);

use App\Models\KnowledgeChunk;
use App\Models\User;
use App\Services\AssistantContextService;
use Illuminate\Http\Request;

$passed = 0;
$failed = 0;

function check(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS {$label}".PHP_EOL;
    } else {
        $failed++;
        echo "FAIL {$label}".($detail !== '' ? " — {$detail}" : '').PHP_EOL;
    }
}

// 0. Ensure knowledge chunks are indexed (safe idempotent check)
$chunkCount = KnowledgeChunk::count();
check('0. knowledge_chunks populated', $chunkCount >= 10, "found {$chunkCount}");

// 1. Guest access blocked (JSON 401 when CSRF token is valid, or 419 without CSRF)
$guestSession = app('session')->driver();
$guestSession->start();
$guestCsrf = $guestSession->token();
$guestReq = Request::create('/assistant/chat', 'POST', ['message' => 'Hello', '_token' => $guestCsrf], [], [], [
    'HTTP_ACCEPT' => 'application/json',
]);
$guestReq->setLaravelSession($guestSession);
$guestRes = $kernel->handle($guestReq);
check('1a. Guest JSON POST /assistant/chat returns 401', $guestRes->getStatusCode() === 401, "got {$guestRes->getStatusCode()}");
$kernel->terminate($guestReq, $guestRes);

// Guest HTML POST /assistant/chat redirects to login (302) or CSRF mismatch (419)
$guestHtmlReq = Request::create('/assistant/chat', 'POST', ['message' => 'Hello']);
$guestHtmlRes = $kernel->handle($guestHtmlReq);
check('1b. Guest HTML POST /assistant/chat blocked', in_array($guestHtmlRes->getStatusCode(), [302, 401, 419], true), "got {$guestHtmlRes->getStatusCode()}");
$kernel->terminate($guestHtmlReq, $guestHtmlRes);

// Load seeded users
$client = User::where('email', 'client@fleetcare.app')->first();
$finance = User::where('email', 'finance@fleetcare.app')->first();
$manager = User::where('email', 'fleet.manager@fleetcare.app')->first();
$driver = User::where('email', 'driver1@fleetcare.app')->first();
$admin = User::where('email', 'admin@fleetcare.app')->first();

check('2. Seeded roles exist (client, finance, manager, driver, super_admin)',
    $client && $finance && $manager && $driver && $admin);

if ($client && $finance && $manager && $driver && $admin) {
    /** @var AssistantContextService $ctx */
    $ctx = app(AssistantContextService::class);

    // 3. Cross-role leakage prevention — client asking for audit logs / maintenance / finance
    $clientAudit = $ctx->retrieve($client, 'audit logs export destroy dispatch insurance policy maintenance threshold', 5);
    $clientChunkIds = array_column($clientAudit['chunks'], 'chunk_id');
    $forbiddenForClient = ['audit-logs-overview', 'rbac-summary-matrix', 'maintenance-policy-thresholds', 'finance-cost-per-km', 'insurance-pipeline-ops', 'csv-import-rules'];
    $leaked = array_intersect($clientChunkIds, $forbiddenForClient);
    check('3a. Client cannot retrieve fleet_manager/finance/audit/maintenance chunks',
        count($leaked) === 0,
        'leaked: '.implode(', ', $leaked));

    // Client CAN retrieve booking portal chunks
    $clientBooking = $ctx->retrieve($client, 'How do I check my booking status?', 5);
    $bookingChunkIds = array_column($clientBooking['chunks'], 'chunk_id');
    check('3b. Client retrieves booking portal chunks',
        in_array('client-bookings-overview', $bookingChunkIds, true) || in_array('client-bookings-cancel', $bookingChunkIds, true),
        'got: '.implode(', ', $bookingChunkIds));

    // 4. Finance cannot receive write-capable insurance ops chunk
    $financeIns = $ctx->retrieve($finance, 'How do I create, edit, renew, or delete an insurance policy?', 5);
    $financeChunkIds = array_column($financeIns['chunks'], 'chunk_id');
    check('4a. Finance does NOT receive operational write insurance chunk',
        ! in_array('insurance-pipeline-ops', $financeChunkIds, true),
        'got: '.implode(', ', $financeChunkIds));
    check('4b. Finance receives read-only insurance chunk',
        in_array('finance-insurance-readonly', $financeChunkIds, true),
        'got: '.implode(', ', $financeChunkIds));

    // 5. Driver cannot retrieve audit-logs or finance or insurance chunks
    $driverCheck = $ctx->retrieve($driver, 'audit logs insurance policy cost per km', 5);
    $driverChunkIds = array_column($driverCheck['chunks'], 'chunk_id');
    $forbiddenForDriver = ['audit-logs-overview', 'finance-cost-per-km', 'finance-insurance-readonly', 'insurance-pipeline-ops'];
    check('5. Driver cannot retrieve audit/finance/insurance chunks',
        count(array_intersect($driverChunkIds, $forbiddenForDriver)) === 0,
        'got: '.implode(', ', $driverChunkIds));

    // 6. Controller direct invocation — validation & retrieval-only JSON shape with citations
    $controller = app(\App\Http\Controllers\AssistantController::class);

    // 6a. Fleet Manager gets clean, FULL (non-truncated) 11-rule dispatch blocking answer with NO dupes or AuditLogController noise
    $fmReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'Why can a vehicle be blocked from dispatch?',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $fmReq->setUserResolver(fn () => $manager);
    $fmRes = $controller->chat($fmReq, $ctx);
    $fmJson = json_decode((string) $fmRes->getContent(), true);
    $fmSourceNames = array_column($fmJson['sources'] ?? [], 'source');
    $uniqueFmSources = array_unique($fmSourceNames);
    $fmIsRag = ($fmJson['mode'] ?? '') === 'rag';
    check('6a. Manager dispatch query returns 200 JSON with dispatch explanation, no dupes, no AuditLog noise',
        $fmRes->getStatusCode() === 200
        && ! empty($fmJson['answer'])
        && ! str_contains((string) ($fmJson['answer'] ?? ''), 'Activ…')
        && ! str_contains((string) ($fmJson['answer'] ?? ''), '```')
        && ($fmIsRag || (str_contains((string) ($fmJson['answer'] ?? ''), '11 blocking checks') && str_contains((string) ($fmJson['answer'] ?? ''), '**11.**')))
        && ! empty($fmSourceNames)
        && count($fmSourceNames) === count($uniqueFmSources)
        && in_array('DispatchService.php', $fmSourceNames, true)
        && ! in_array('AuditLogController.php', $fmSourceNames, true)
        && count(array_filter($fmSourceNames, fn ($s) => ! str_starts_with($s, 'Live:'))) <= 3,
        'sources: '.implode(', ', $fmSourceNames));

    // 6i. Super Admin asking 'read-only analytics' does NOT see Finance-only copy and gets live Fleet Overview
    $saReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'read-only analytics',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $saReq->setUserResolver(fn () => $admin);
    $saRes = $controller->chat($saReq, $ctx);
    $saJson = json_decode((string) $saRes->getContent(), true);
    $saSourceNames = array_column($saJson['sources'] ?? [], 'source');
    check('6i. Super Admin read-only analytics is tailored to Super Admin with live Fleet Overview',
        $saRes->getStatusCode() === 200
        && ! str_contains((string) ($saJson['answer'] ?? ''), 'Finance accounts land on')
        && in_array('Live: vehicles', $saSourceNames, true),
        'sources: '.implode(', ', $saSourceNames));

    // 6j. Broad 'what\'s current status' returns rich live summary for Super Admin
    $stReq = Request::create('/assistant/chat', 'POST', [
        'message' => "what's current status",
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $stReq->setUserResolver(fn () => $admin);
    $stRes = $controller->chat($stReq, $ctx);
    $stJson = json_decode((string) $stRes->getContent(), true);
    $stSourceNames = array_column($stJson['sources'] ?? [], 'source');
    check('6j. Super Admin current status returns live fleet, trips, work orders, and insurance',
        $stRes->getStatusCode() === 200
        && in_array('Live: vehicles', $stSourceNames, true)
        && in_array('Live: work_orders', $stSourceNames, true)
        && in_array('Live: insurance_policies', $stSourceNames, true)
        && in_array('Live: trips', $stSourceNames, true));

    // 6k. 'what about work orders' returns live Work Orders summary + docs
    $woReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'what about work orders',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $woReq->setUserResolver(fn () => $admin);
    $woRes = $controller->chat($woReq, $ctx);
    $woJson = json_decode((string) $woRes->getContent(), true);
    $woSourceNames = array_column($woJson['sources'] ?? [], 'source');
    check('6k. Work orders query returns live Work Orders summary',
        $woRes->getStatusCode() === 200
        && in_array('Live: work_orders', $woSourceNames, true));

    // 6g. Greeting fast path ("hi" / "hello") returns role-aware welcome with 0 sources
    foreach (['hi', 'hello'] as $greet) {
        $gReq = Request::create('/assistant/chat', 'POST', [
            'message' => $greet,
        ], [], [], ['HTTP_ACCEPT' => 'application/json']);
        $gReq->setUserResolver(fn () => $manager);
        $gRes = $controller->chat($gReq, $ctx);
        $gJson = json_decode((string) $gRes->getContent(), true);
        check("6g. Greeting '{$greet}' returns greeting mode with 0 sources and no doc leakage",
            $gRes->getStatusCode() === 200
            && ($gJson['mode'] ?? '') === 'greeting'
            && count($gJson['sources'] ?? []) === 0
            && ! str_contains((string) ($gJson['answer'] ?? ''), 'DispatchService')
            && ! str_contains((string) ($gJson['answer'] ?? ''), 'README.md'),
            'got mode='.($gJson['mode'] ?? '').' sources='.count($gJson['sources'] ?? []));
    }

    // 6h. Client greeting returns client-scoped booking welcome with 0 sources
    $cgReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'hi',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $cgReq->setUserResolver(fn () => $client);
    $cgRes = $controller->chat($cgReq, $ctx);
    $cgJson = json_decode((string) $cgRes->getContent(), true);
    check('6h. Client greeting is scoped to bookings with 0 sources',
        $cgRes->getStatusCode() === 200
        && ($cgJson['mode'] ?? '') === 'greeting'
        && count($cgJson['sources'] ?? []) === 0
        && str_contains((string) ($cgJson['answer'] ?? ''), 'booking'));

    // 6b. Client chat returns scoped answer with citations via live route (confirming RestrictClientPortal didn't block)
    $clientReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'How do I check my booking status?',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $clientReq->setUserResolver(fn () => $client);
    $clientRes = $controller->chat($clientReq, $ctx);
    $clientJson = json_decode((string) $clientRes->getContent(), true);
    check('6b. Client chat returns 200 with booking citations',
        $clientRes->getStatusCode() === 200
        && ! empty($clientJson['sources'])
        && ($clientJson['role'] ?? '') === 'client');

    // 6c. Finance chat live lookup mentions read-only / insurance counts
    $finReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'Which insurance policies are expiring soon?',
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $finReq->setUserResolver(fn () => $finance);
    $finRes = $controller->chat($finReq, $ctx);
    $finJson = json_decode((string) $finRes->getContent(), true);
    $finSourceNames = array_column($finJson['sources'] ?? [], 'source');
    check('6c. Finance chat returns 200 with live insurance summary & citations',
        $finRes->getStatusCode() === 200
        && ! empty($finJson['answer'])
        && in_array('Live: insurance_policies', $finSourceNames, true)
        && ! empty($finJson['sources']));

    // 6d. Empty message fails validation (422)
    $emptyCaught = false;
    try {
        $badReq = Request::create('/assistant/chat', 'POST', ['message' => '']);
        $badReq->setUserResolver(fn () => $manager);
        $controller->chat($badReq, $ctx);
    } catch (\Illuminate\Validation\ValidationException $e) {
        $emptyCaught = true;
    }
    check('6d. Empty message rejected by validation', $emptyCaught);

    // 6e. Oversized message (>1000 chars) fails validation
    $bigCaught = false;
    try {
        $bigReq = Request::create('/assistant/chat', 'POST', ['message' => str_repeat('a', 1001)]);
        $bigReq->setUserResolver(fn () => $manager);
        $controller->chat($bigReq, $ctx);
    } catch (\Illuminate\Validation\ValidationException $e) {
        $bigCaught = true;
    }
    check('6e. Oversized message (>1000 chars) rejected by validation', $bigCaught);

    // 6f. Client HTTP route check via Kernel (verifies withoutMiddleware(RestrictClientPortal) works)
    $sessionStore = app('session')->driver();
    $sessionStore->start();
    $csrf = $sessionStore->token();
    $routeCheckReq = Request::create('/assistant/chat', 'POST', [
        'message' => 'How do I check my booking status?',
        '_token'  => $csrf,
    ], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $routeCheckReq->setLaravelSession($sessionStore);
    auth()->guard()->setUser($client);
    $routeCheckRes = $kernel->handle($routeCheckReq);
    check('6f. Client POST /assistant/chat via HTTP Kernel returns 200 (not 403)',
        $routeCheckRes->getStatusCode() === 200,
        "got {$routeCheckRes->getStatusCode()}");
    $kernel->terminate($routeCheckReq, $routeCheckRes);
}

echo PHP_EOL."Assistant verification: {$passed} passed, {$failed} failed.".PHP_EOL;
exit($failed === 0 ? 0 : 1);
