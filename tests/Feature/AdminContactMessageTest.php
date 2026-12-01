<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminContactMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_a_submitted_contact_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $contactMessage = ContactMessage::create([
            'name' => 'Nguyen Van A',
            'email' => 'visitor@example.test',
            'message' => 'Can ho tro toi khong?',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.contact-messages.destroy', $contactMessage))
            ->assertRedirect(route('admin.contact-messages.index'))
            ->assertSessionHas('success', 'Liên hệ đã được xóa.');

        $this->assertDatabaseMissing('contact_messages', ['id' => $contactMessage->id]);
    }

    public function test_non_admin_cannot_delete_a_submitted_contact_message(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $contactMessage = ContactMessage::create([
            'name' => 'Nguyen Van A',
            'email' => 'visitor@example.test',
            'message' => 'Can ho tro toi khong?',
        ]);

        $this->actingAs($customer)
            ->delete(route('admin.contact-messages.destroy', $contactMessage))
            ->assertForbidden();

        $this->assertDatabaseHas('contact_messages', ['id' => $contactMessage->id]);
    }
}
