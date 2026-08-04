<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_redirects_to_clubs(): void
    {
        $this->get('/')->assertRedirect('/clubs');
    }

    public function test_clubs_index_is_successful(): void
    {
        $this->get('/clubs')->assertOk();
    }
}
