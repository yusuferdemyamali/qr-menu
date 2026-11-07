<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class RedisSmokeTest extends TestCase
{
    public function test_redis_connection_responds_to_ping(): void
    {
        $this->assertSame('PONG', (string) Redis::connection()->ping());
    }
}
