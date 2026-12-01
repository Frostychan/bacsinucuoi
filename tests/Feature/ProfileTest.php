<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
        $response->assertSee('Thông tin khách hàng');
        $response->assertSee('Người liên hệ khẩn cấp');
    }

    public function test_customer_header_has_requested_navigation_and_links_their_name_to_profile(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Khách hàng MedCare']);

        $response = $this->actingAs($customer)->get(route('patient.dashboard'));

        $navigationStart = strpos($response->getContent(), '<nav class="topnav"');
        $this->assertNotFalse($navigationStart);

        $navigation = substr($response->getContent(), $navigationStart, strpos($response->getContent(), '</nav>', $navigationStart) - $navigationStart);
        preg_match_all('/<a href="([^"]+)" class="nav-link/', $navigation, $links);

        $this->assertSame([
            route('dashboard'),
            route('contact.create'),
            route('catalog.specialties'),
            route('catalog.doctors'),
            route('patient.appointments.create'),
            route('patient.appointments.index'),
            route('catalog.services'),
        ], $links[1]);
        $response->assertSee('customer-profile-link', false);
        $response->assertSee('href="'.route('profile.edit').'"', false);
        $response->assertSee('Khách hàng MedCare</a>', false);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_user_can_upload_an_avatar_and_replace_the_previous_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/previous.jpg', 'previous image');
        $user = User::factory()->create();
        $user->avatar_path = 'avatars/previous.jpg';
        $user->save();

        $response = $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar' => UploadedFile::fake()->create('avatar.png', 100, 'image/png'),
        ]);

        $response->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertNotSame('avatars/previous.jpg', $user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);
        Storage::disk('public')->assertMissing('avatars/previous.jpg');

        $this->get(route('profile.edit'))
            ->assertSee('Ảnh đại diện hiện tại')
            ->assertSee('storage/'.$user->avatar_path, false);
    }

    public function test_user_can_remove_their_avatar(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/current.png', 'current image');
        $user = User::factory()->create();
        $user->avatar_path = 'avatars/current.png';
        $user->save();

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertSee('name="remove_avatar"', false)
            ->assertSee('Xóa ảnh đại diện khi lưu nếu không chọn ảnh mới');

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'remove_avatar' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertNull($user->refresh()->avatar_path);
        Storage::disk('public')->assertMissing('avatars/current.png');
    }

    public function test_profile_update_keeps_the_current_avatar_without_a_removal_request(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/current.png', 'current image');
        $user = User::factory()->create();
        $user->avatar_path = 'avatars/current.png';
        $user->save();

        $this->actingAs($user)
            ->patch(route('profile.update'), [
                'name' => 'Updated Name',
                'email' => $user->email,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('avatars/current.png', $user->refresh()->avatar_path);
        Storage::disk('public')->assertExists('avatars/current.png');
    }

    public function test_invalid_avatar_removal_value_does_not_remove_the_current_avatar(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/current.png', 'current image');
        $user = User::factory()->create();
        $user->avatar_path = 'avatars/current.png';
        $user->save();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'remove_avatar' => 'yes',
            ])
            ->assertSessionHasErrors('remove_avatar');

        $this->assertSame('avatars/current.png', $user->refresh()->avatar_path);
        Storage::disk('public')->assertExists('avatars/current.png');
    }

    public function test_user_cannot_upload_a_non_image_as_an_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => UploadedFile::fake()->create('avatar.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->refresh()->avatar_path);
        Storage::disk('public')->assertDirectoryEmpty('avatars');
    }

    public function test_user_cannot_set_an_avatar_storage_path_directly(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'avatar_path' => 'avatars/untrusted.png',
        ])->assertRedirect(route('profile.edit'));

        $this->assertNull($user->refresh()->avatar_path);
    }

    public function test_profile_name_cannot_be_changed_to_another_users_name(): void
    {
        $user = User::factory()->create(['name' => 'Current Name']);
        User::factory()->create(['name' => 'Taken Name']);

        $response = $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => 'Taken Name',
            'email' => $user->email,
        ]);

        $response->assertSessionHasErrors([
            'name' => 'Họ và tên này đã được sử dụng. Vui lòng chọn tên khác.',
        ]);
        $this->assertSame('Current Name', $user->refresh()->name);
    }

    public function test_customer_can_update_contact_and_emergency_contact_information(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $response = $this->actingAs($user)->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '0901234567',
            'date_of_birth' => '1990-05-20',
            'gender' => 'female',
            'address' => '12 Nguyen Trai, Ho Chi Minh City',
            'emergency_contact_name' => 'Nguyen Van An',
            'emergency_contact_phone' => '0912345678',
            'emergency_contact_relationship' => 'Brother',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'phone' => '0901234567',
            'gender' => 'female',
            'address' => '12 Nguyen Trai, Ho Chi Minh City',
            'emergency_contact_name' => 'Nguyen Van An',
            'emergency_contact_phone' => '0912345678',
            'emergency_contact_relationship' => 'Brother',
        ]);
        $this->assertSame('1990-05-20', $user->refresh()->date_of_birth->toDateString());
    }

    public function test_doctor_can_update_contact_and_emergency_contact_information(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);

        $this->actingAs($doctor)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Thông tin bác sĩ')
            ->assertSee('Người liên hệ khẩn cấp');

        $this->actingAs($doctor)->patch(route('profile.update'), [
            'name' => $doctor->name,
            'email' => $doctor->email,
            'phone' => '0901234567',
            'date_of_birth' => '1985-05-20',
            'gender' => 'female',
            'address' => '12 Nguyen Trai, Ho Chi Minh City',
            'emergency_contact_name' => 'Nguyen Van An',
            'emergency_contact_phone' => '0912345678',
            'emergency_contact_relationship' => 'Brother',
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $this->assertDatabaseHas('users', [
            'id' => $doctor->id,
            'phone' => '0901234567',
            'gender' => 'female',
            'address' => '12 Nguyen Trai, Ho Chi Minh City',
            'emergency_contact_name' => 'Nguyen Van An',
            'emergency_contact_phone' => '0912345678',
            'emergency_contact_relationship' => 'Brother',
        ]);
        $this->assertSame('1985-05-20', $doctor->refresh()->date_of_birth->toDateString());
    }

    public function test_customer_cannot_save_a_future_date_of_birth_or_invalid_gender(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $response = $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => $user->name,
            'email' => $user->email,
            'date_of_birth' => today()->addDay()->toDateString(),
            'gender' => 'unknown',
        ]);

        $response->assertSessionHasErrors(['date_of_birth', 'gender']);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'date_of_birth' => null,
            'gender' => null,
        ]);
    }

    public function test_admin_cannot_update_customer_contact_fields(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'phone' => '0900000000',
        ]);

        $response = $this->actingAs($admin)->patch('/profile', [
            'name' => $admin->name,
            'email' => $admin->email,
            'phone' => '0911111111',
            'emergency_contact_name' => 'Unexpected Contact',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertSame('0900000000', $admin->refresh()->phone);
        $this->assertNull($admin->emergency_contact_name);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('avatars/account.jpg', 'avatar image');
        $user = User::factory()->create();
        $user->avatar_path = 'avatars/account.jpg';
        $user->save();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
        Storage::disk('public')->assertMissing('avatars/account.jpg');
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
