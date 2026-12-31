<?php

namespace Tests\Unit;

use App\Services\ReacherService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReacherServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['reacher.base_url' => 'http://reacher.test:8080', 'reacher.secret' => 'top-secret']);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'input' => 'someone@example.com',
            'is_reachable' => 'safe',
            'syntax' => ['domain' => 'example.com', 'is_valid_syntax' => true, 'username' => 'someone'],
            'mx' => ['accepts_mail' => true, 'records' => ['mx.example.com.']],
            'misc' => ['is_disposable' => false, 'is_role_account' => false],
            'smtp' => [
                'can_connect_smtp' => true,
                'is_deliverable' => true,
                'is_disabled' => false,
                'has_full_inbox' => false,
                'is_catch_all' => false,
            ],
        ], $overrides);
    }

    public function test_sends_documented_request_and_normalizes_valid_response(): void
    {
        Http::fake([
            'reacher.test:8080/v0/check_email' => Http::response($this->payload(), 200),
        ]);

        $result = app(ReacherService::class)->verify('someone@example.com');

        Http::assertSent(fn ($request) => $request->url() === 'http://reacher.test:8080/v0/check_email'
            && $request['to_email'] === 'someone@example.com'
            && $request->hasHeader('x-reacher-secret', 'top-secret'));

        $this->assertSame('VALID', $result['status']);
        $this->assertSame(['mx.example.com.'], $result['mx_records']);
        $this->assertFalse($result['is_disposable']);
        $this->assertFalse($result['is_role_based']);
        $this->assertFalse($result['is_catch_all']);
        $this->assertGreaterThan(0, $result['verification_duration_ms']);
    }

    public function test_unknown_smtp_response_is_never_classified_invalid(): void
    {
        Http::fake([
            'reacher.test:8080/v0/check_email' => Http::response($this->payload([
                'is_reachable' => 'unknown',
                'smtp' => ['can_connect_smtp' => false, 'is_deliverable' => null, 'is_disabled' => false, 'is_catch_all' => false],
            ]), 200),
        ]);

        $result = app(ReacherService::class)->verify('someone@example.com');
        $this->assertSame('UNKNOWN', $result['status']);
    }

    public function test_catch_all_disposable_role_based_and_invalid(): void
    {
        Http::fake([
            'reacher.test:8080/v0/check_email' => Http::sequence()
                ->push($this->payload(['smtp' => ['can_connect_smtp' => true, 'is_deliverable' => true, 'is_catch_all' => true]]))
                ->push($this->payload(['misc' => ['is_disposable' => true, 'is_role_account' => false]]))
                ->push($this->payload(['misc' => ['is_disposable' => false, 'is_role_account' => true]]))
                ->push($this->payload(['syntax' => ['is_valid_syntax' => false]]))
                ->push($this->payload(['mx' => ['accepts_mail' => false, 'records' => []]])),
        ]);

        $service = app(ReacherService::class);
        $this->assertSame('CATCH_ALL', $service->verify('a@example.com')['status']);
        $this->assertSame('DISPOSABLE', $service->verify('b@example.com')['status']);
        $this->assertSame('ROLE_BASED', $service->verify('c@example.com')['status']);
        $this->assertSame('INVALID', $service->verify('d@example.com')['status']);
        $this->assertSame('INVALID', $service->verify('e@example.com')['status']);
    }

    public function test_timeouts_and_connection_failures_are_retryable(): void
    {
        Http::fake([
            'reacher.test:8080/v0/check_email' => Http::failedConnection(new ConnectionException('cURL error 28: timed out')),
        ]);

        $result = app(ReacherService::class)->verify('someone@example.com');
        $this->assertSame('TIMEOUT', $result['status']);
        $this->assertTrue($result['retryable']);
    }
}
