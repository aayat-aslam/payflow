<?php

namespace Tests\Feature;

use Tests\TestCase;

class BroadcastingAuthTest extends TestCase
{
    public function test_channel_authorization_is_under_the_api_prefix_and_needs_login(): void
    {
        // The frontend calls this URL; a 404 here silently stops live updates.
        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1.1',
            'channel_name' => 'private-payments.1',
        ])->assertUnauthorized();
    }
}
