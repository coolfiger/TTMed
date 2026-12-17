<?php

namespace Tests\Feature\Patients;

use App\Livewire\Tenant\Patients\PatientProfile;
use App\Models\Tenant\Patient;
use App\Models\Tenant\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PhoneNumberTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/tenant', '--force' => true]);
    }

    private function user(array $perms): User
    {
        $db = DB::connection('tenant');
        $role = $db->table('roles')->insertGetId(['name' => 'R' . uniqid(), 'slug' => 'r.' . uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($perms as $slug) {
            $pid = $db->table('permissions')->where('slug', $slug)->value('id') ?? $db->table('permissions')->insertGetId(['slug' => $slug, 'name' => $slug, 'module' => 'x']);
            $db->table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $pid]);
        }
        $u = User::on('tenant')->forceCreate(['username' => 'u' . uniqid(), 'name' => 'Staff', 'password' => 'x', 'is_active' => true]);
        $db->table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role]);
        return $u;
    }

    public function test_numbers_are_read_against_the_country_and_stored_for_sms(): void
    {
        foreach (['777-1234', '7771234', '868-777-1234', '1-868-777-1234', '+1 (868) 777 1234'] as $typed) {
            $this->assertSame('+18687771234', PhoneNumber::normalize($typed, 'Trinidad and Tobago'), $typed);
        }
        $this->assertSame('+18687771234', PhoneNumber::normalize('777-1234', null), 'blank country means Trinidad and Tobago');
        $this->assertSame('+12465551234', PhoneNumber::normalize('555-1234', 'Barbados'));
        $this->assertSame('+12465551234', PhoneNumber::normalize('1-246-555-1234', 'Trinidad and Tobago'), 'a number from another island, typed in full');
        $this->assertSame('+447911123456', PhoneNumber::normalize('07911 123456', 'United Kingdom'));
        $this->assertSame('+447911123456', PhoneNumber::normalize('+44 7911 123456', 'Other'));
        $this->assertFalse(PhoneNumber::normalize('777-1234', 'Other'), 'unlisted country needs the full number');
        foreach (['777-123', 'call me', '868-077-1234'] as $bad) $this->assertFalse(PhoneNumber::normalize($bad, null), $bad);
        $this->assertNull(PhoneNumber::normalize('  ', null));

        $this->assertSame('1-868-777-1234', PhoneNumber::display('+18687771234'));
        $this->assertSame('777-1234', PhoneNumber::local('+18687771234', 'Trinidad and Tobago'));
        $this->assertSame('1-246-555-1234', PhoneNumber::local('+12465551234', 'Trinidad and Tobago'));
        $this->assertSame('18687771234', PhoneNumber::forWhatsApp('+18687771234'));
        $this->assertSame('+18687771234', PhoneNumber::forSms('+18687771234'));
        $this->assertNull(PhoneNumber::forSms('868-777-1234'), 'an unconverted value is never sent');
    }

    public function test_saving_a_patient_stores_e164_and_search_finds_it_by_the_local_number(): void
    {
        $p = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Asha', 'last_name' => 'Persad', 'phone_primary' => '777-1234', 'phone_secondary' => '868 620 5555']);
        $this->assertSame('+18687771234', $p->fresh()->phone_primary);
        $this->assertSame('+18686205555', $p->fresh()->phone_secondary);
        $this->assertSame('1-868-777-1234', $p->fresh()->phone_display);

        foreach (['777-1234', '868-777-1234', '1-868-777-1234'] as $term) {
            $this->assertSame([$p->id], Patient::on('tenant')->search($term)->pluck('id')->all(), $term);
        }
        // Changing the country re-reads a local number that was never converted.
        DB::connection('tenant')->table('patients')->where('id', $p->id)->update(['phone_primary' => '555-1234']);
        $p->fresh()->update(['country' => 'Barbados']);
        $this->assertSame('+12465551234', $p->fresh()->phone_primary);
    }

    public function test_profile_edit_shows_the_local_part_and_rejects_bad_numbers(): void
    {
        $rec = $this->user(['patients.view', 'patients.edit']);
        $p = Patient::on('tenant')->create(['patient_number' => 'PT-000001', 'first_name' => 'Asha', 'last_name' => 'Persad', 'phone_primary' => '+18687771234']);
        Livewire::actingAs($rec, 'tenant')->test(PatientProfile::class, ['id' => $p->id])
            ->assertSet('editPhone', '777-1234')->assertSee('1-868-777-1234')
            ->set('editPhone', '12345')->call('saveContact')->assertHasErrors('editPhone')
            ->set('editPhone', '620-9999')->call('saveContact')->assertHasNoErrors()
            ->assertSet('editPhone', '620-9999');
        $this->assertSame('+18686209999', $p->fresh()->phone_primary);
    }
}
