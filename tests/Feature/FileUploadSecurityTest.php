<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class FileUploadSecurityTest extends TestCase
{
    public function test_guest_file_upload_and_document_routes_require_authentication(): void
    {
        foreach ([
            ['POST', '/upload_picture'],
            ['POST', '/upload-kyc'],
            ['POST', '/make-deposit'],
            ['POST', '/activate-bot'],
            ['POST', '/save-trader'],
            ['POST', '/update-btc'],
            ['GET', '/manager/users/1/uploads/id-card'],
        ] as [$method, $uri]) {
            $response = $this->call($method, $uri);

            $response->assertRedirect(route('login'));
        }
    }

    public function test_non_admin_cannot_upload_trader_images(): void
    {
        $user = new User();
        $user->setAttribute('user_type', '0');

        $this->actingAs($user)
            ->post('/save-trader')
            ->assertForbidden();

        $this->get('/manager/users/1/uploads/id-card')
            ->assertForbidden();
    }

    public function test_profile_upload_rejects_non_image_files(): void
    {
        $this->actingAs(new User())
            ->post('/upload_picture', [
                'image' => UploadedFile::fake()->create('payload.php', 10, 'image/jpeg'),
            ])
            ->assertSessionHasErrors('image');
    }

    public function test_kyc_upload_rejects_non_image_files(): void
    {
        $this->actingAs(new User())
            ->post('/upload-kyc', [
                'card' => UploadedFile::fake()->create('card.php', 10, 'image/jpeg'),
                'pass' => UploadedFile::fake()->create('passport.php', 10, 'image/jpeg'),
            ])
            ->assertSessionHasErrors(['card', 'pass']);
    }
}
