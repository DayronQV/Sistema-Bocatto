<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ApiStatusTest extends TestCase
{
    public function test_status_returns_public_json_without_authentication(): void
    {
        $this->get('/api/status')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonStructure(['data' => ['status', 'message']]);
    }

    public function test_unknown_api_route_returns_404_json_even_for_html_requests(): void
    {
        $this->get('/api/not-found', ['Accept' => 'text/html'])
            ->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message']);
    }

    #[TestWith(['/login'])]
    #[TestWith(['/register'])]
    #[TestWith(['/forgot-password'])]
    #[TestWith(['/dashboard'])]
    #[TestWith(['/profile'])]
    public function test_backend_does_not_serve_frontend_authentication_pages(string $path): void
    {
        $this->get($path)->assertNotFound();
    }
}
