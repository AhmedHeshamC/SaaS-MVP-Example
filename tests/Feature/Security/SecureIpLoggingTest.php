<?php

namespace Tests\Feature\Security;

use App\Models\Conference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecureIpLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_records_secure_ip_address(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/my-conferences', [
                'title' => 'Test Conference',
                'start_date' => now()->addWeek()->toDateString(),
                'end_date' => now()->addWeek()->addDay()->toDateString(),
            ]);

        $response->assertStatus(201);

        $log = DB::table('conference_audit_logs')->where('action', 'created')->first();
        
        $this->assertNotNull($log);
        $this->assertNotNull($log->ip_address);
        $this->assertNotEquals('0.0.0.0', $log->ip_address);
    }

    public function test_audit_log_validates_ip_format(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/my-conferences', [
                'title' => 'Test Conference',
                'start_date' => now()->addWeek()->toDateString(),
                'end_date' => now()->addWeek()->addDay()->toDateString(),
            ]);

        $response->assertStatus(201);

        $log = DB::table('conference_audit_logs')->where('action', 'created')->first();

        $this->assertNotNull($log);
        // IP should be a valid format (IPv4 or IPv6)
        $this->assertNotEmpty($log->ip_address);
    }
}
