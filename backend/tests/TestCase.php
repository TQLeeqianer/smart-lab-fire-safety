<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests must never send a simulated alert to the real Telegram group.
        config([
            'services.telegram.bot_token' => null,
            'services.telegram.chat_id' => null,
        ]);
        Http::preventStrayRequests();
    }
}
