<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientAppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_appointment_form_includes_datetime_and_patient_age_fields(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $response = $this->actingAs($customer)->get(route('patient.appointments.create'));

        $response->assertSee('name="appointment_date"', false);
        $response->assertSee('name="starts_at"', false);
        $response->assertSee('name="patient_age"', false);
    }

    public function test_customer_sees_weekly_schedule_for_only_the_eight_sample_doctors(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        foreach (range(1, 9) as $number) {
            $this->createDoctor(sprintf('doctor%03d@medcare.test', $number));
        }

        $response = $this->actingAs($customer)->get(route('patient.appointments.create'));

        $this->assertSame(88, substr_count($response->getContent(), 'class="booking-work-doctor-name"'));
        $response->assertSee('Lịch làm việc trong tuần');
        $response->assertSee('Thứ 2');
        $response->assertSee('Thứ 3');
        $response->assertSee('Thứ 4');
        $response->assertSee('Thứ 5');
        $response->assertSee('Thứ 6');
        $response->assertSee('Thứ 7');
        $response->assertSee('Chủ nhật');
        $response->assertSee('08:00–09:00');
        $response->assertSee('09:00–10:00');
        $response->assertSee('10:00–11:00');
        $response->assertSee('11:00–12:00');
        $response->assertSee('12:00–13:00');
        $response->assertSee('13:00–14:00');
        $response->assertSee('16:00–17:00');
        $response->assertSee('Nghỉ trưa');
    }

    public function test_sample_doctor_slots_follow_the_weekly_schedule_and_break(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = $this->createDoctor('doctor001@medcare.test');

        $weekdaySlots = $this->actingAs($customer)
            ->getJson(route('booking.doctors.availability', $doctor).'?date=2030-01-07')
            ->assertOk()
            ->json('slots');
        $weekdayValues = collect($weekdaySlots)->pluck('value')->all();
        $this->assertContains('2030-01-07T11:30', $weekdayValues);
        $this->assertNotContains('2030-01-07T12:00', $weekdayValues);
        $this->assertNotContains('2030-01-07T12:30', $weekdayValues);
        $this->assertContains('2030-01-07T13:00', $weekdayValues);
        $this->assertContains('2030-01-07T16:30', $weekdayValues);

        $saturdaySlots = $this->actingAs($customer)
            ->getJson(route('booking.doctors.availability', $doctor).'?date=2030-01-12')
            ->assertOk()
            ->json('slots');
        $saturdayValues = collect($saturdaySlots)->pluck('value')->all();
        $this->assertContains('2030-01-12T11:30', $saturdayValues);
        $this->assertNotContains('2030-01-12T12:00', $saturdayValues);

        $sundaySlots = $this->actingAs($customer)
            ->getJson(route('booking.doctors.availability', $doctor).'?date=2030-01-13')
            ->assertOk()
            ->json('slots');
        $this->assertSame([], $sundaySlots);
    }

    public function test_customer_cannot_book_a_sample_doctor_during_the_lunch_break(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = $this->createDoctor('doctor001@medcare.test');

        $response = $this->actingAs($customer)->from(route('patient.appointments.create'))
            ->post(route('patient.appointments.store'), [
                'doctor_id' => $doctor->id,
                'appointment_date' => '2030-01-07',
                'starts_at' => '2030-01-07T12:00',
                'patient_age' => 35,
                'reason' => 'Khám tổng quát',
            ]);

        $response->assertSessionHasErrors('starts_at');
        $this->assertSame(0, Appointment::count());
    }

    public function test_non_sample_doctors_keep_the_default_hours_on_sunday(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = $this->createDoctor('regular-doctor@medcare.test');

        $response = $this->actingAs($customer)
            ->getJson(route('booking.doctors.availability', $doctor).'?date=2030-01-13')
            ->assertOk();

        $slotValues = collect($response->json('slots'))->pluck('value')->all();
        $this->assertContains('2030-01-13T08:00', $slotValues);
        $this->assertContains('2030-01-13T12:00', $slotValues);
        $this->assertContains('2030-01-13T16:30', $slotValues);
    }

    public function test_customer_can_submit_appointment_using_form_datetime_and_age_fields(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = User::factory()->create(['role' => 'doctor']);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'consultation_fee' => 300000,
            'slot_duration' => 30,
            'is_accepting' => true,
        ]);
        $startsAt = now()->addDay()->setTime(10, 0);

        $response = $this->actingAs($customer)->post(route('patient.appointments.store'), [
            'doctor_id' => $doctor->id,
            'appointment_date' => $startsAt->format('Y-m-d'),
            'starts_at' => $startsAt->format('Y-m-d\TH:i'),
            'patient_age' => 35,
            'reason' => 'Khám tổng quát',
        ]);

        $response->assertRedirect(route('patient.appointments.payment', Appointment::query()->latest('id')->firstOrFail()));
        $this->assertDatabaseHas('appointments', [
            'patient_id' => $customer->id,
            'doctor_id' => $doctor->id,
            'starts_at' => $startsAt->format('Y-m-d H:i:s'),
            'patient_age' => 35,
            'consultation_fee' => 300000,
            'reason' => 'Khám tổng quát',
            'status' => 'pending',
        ]);
    }

    public function test_customer_must_provide_datetime_and_patient_age_to_create_appointment(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = User::factory()->create(['role' => 'doctor']);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'is_accepting' => true,
        ]);

        $response = $this->actingAs($customer)->from(route('patient.appointments.create'))
            ->post(route('patient.appointments.store'), [
                'doctor_id' => $doctor->id,
                'reason' => 'Khám tổng quát',
            ]);

        $response->assertSessionHasErrors([
            'appointment_date' => 'Vui lòng chọn ngày khám.',
            'starts_at' => 'Vui lòng chọn khung giờ còn trống.',
            'patient_age' => 'Vui lòng nhập tuổi bệnh nhân.',
        ]);
        $this->assertSame(0, Appointment::count());
    }

    public function test_customer_can_see_available_slots_and_not_slots_already_booked(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = User::factory()->create(['role' => 'doctor']);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'slot_duration' => 30,
            'is_accepting' => true,
        ]);
        $appointmentDate = now()->addDays(4)->format('Y-m-d');
        $bookedStart = now()->addDays(4)->setTime(10, 0);
        Appointment::create([
            'patient_id' => $customer->id,
            'doctor_id' => $doctor->id,
            'starts_at' => $bookedStart,
            'ends_at' => $bookedStart->copy()->addMinutes(30),
            'status' => 'confirmed',
            'reason' => 'Existing booking',
        ]);

        $response = $this->actingAs($customer)
            ->getJson(route('booking.doctors.availability', $doctor).'?date='.$appointmentDate);

        $response->assertOk();
        $slotValues = collect($response->json('slots'))->pluck('value')->all();
        $this->assertContains($appointmentDate.'T08:00', $slotValues);
        $this->assertNotContains($appointmentDate.'T10:00', $slotValues);
    }

    public function test_customer_cannot_book_outside_the_doctors_scheduled_hours(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $doctor = User::factory()->create(['role' => 'doctor']);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'slot_duration' => 30,
            'is_accepting' => true,
        ]);
        $startsAt = now()->addDays(2)->setTime(7, 30);

        $response = $this->actingAs($customer)->from(route('patient.appointments.create'))
            ->post(route('patient.appointments.store'), [
                'doctor_id' => $doctor->id,
                'appointment_date' => $startsAt->format('Y-m-d'),
                'starts_at' => $startsAt->format('Y-m-d\TH:i'),
                'patient_age' => 35,
                'reason' => 'Khám tổng quát',
            ]);

        $response->assertSessionHasErrors('starts_at');
        $this->assertSame(0, Appointment::count());
    }

    private function createDoctor(string $email): User
    {
        $doctor = User::factory()->create([
            'email' => $email,
            'role' => 'doctor',
        ]);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'slot_duration' => 30,
            'is_accepting' => true,
        ]);

        return $doctor;
    }
}
