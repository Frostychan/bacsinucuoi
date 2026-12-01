<?php

namespace Tests\Feature;

use App\Models\Specialty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSpecialtyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_update_and_hide_a_specialty(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.specialties.index'))
            ->assertOk()
            ->assertSee('Chuyên khoa')
            ->assertSee(route('admin.specialties.index'), false);

        $this->post(route('admin.specialties.store'), [
            'name' => 'Tim mạch kiểm thử',
            'description' => 'Mô tả ban đầu.',
        ])->assertRedirect(route('admin.specialties.index'));

        $specialty = Specialty::query()->where('name', 'Tim mạch kiểm thử')->firstOrFail();
        $this->assertTrue($specialty->is_active);

        $this->patch(route('admin.specialties.update', $specialty), [
            'name' => 'Tim mạch cập nhật',
            'description' => 'Mô tả đã cập nhật.',
            'is_active' => '0',
        ])->assertRedirect(route('admin.specialties.index'));

        $this->assertDatabaseHas('specialties', [
            'id' => $specialty->id,
            'name' => 'Tim mạch cập nhật',
            'description' => 'Mô tả đã cập nhật.',
            'is_active' => false,
        ]);
        $this->get(route('catalog.specialties'))->assertDontSee('Tim mạch cập nhật');
    }

    public function test_non_admin_cannot_manage_specialties(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->get(route('admin.specialties.index'))
            ->assertForbidden();

        $this->actingAs($customer)
            ->post(route('admin.specialties.store'), ['name' => 'Không được phép'])
            ->assertForbidden();

        $this->assertDatabaseMissing('specialties', ['name' => 'Không được phép']);
    }

    public function test_admin_cannot_create_a_duplicate_specialty(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Specialty::create(['name' => 'Da liễu']);

        $this->actingAs($admin)
            ->from(route('admin.specialties.index'))
            ->post(route('admin.specialties.store'), ['name' => 'Da liễu'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('specialties', 1);
    }
}
