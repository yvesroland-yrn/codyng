<?php

namespace Tests\Feature;

use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Models\Prospect;
use App\Models\ProspectReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProspectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    public function test_user_creates_prospect_with_normalized_phone(): void
    {
        $user = $this->actingAsRole(Role::SalesRep);

        $this->postJson('/api/v1/prospects', [
            'first_name' => 'Adjoua',
            'last_name' => 'Yao',
            'phone' => '07 07 12 34 56',
            'city' => 'Abidjan',
            'interests' => ['bien-être'],
        ])->assertCreated()
            ->assertJsonPath('data.phone_normalized', '+2250707123456')
            ->assertJsonPath('data.stage.value', 'new')
            ->assertJsonPath('data.user_id', $user->id);
    }

    public function test_duplicate_phone_is_rejected_with_409(): void
    {
        $user = $this->actingAsRole();
        Prospect::factory()->for($user)->create(['phone' => '+2250707123456', 'phone_normalized' => '+2250707123456']);

        $this->postJson('/api/v1/prospects', ['first_name' => 'Autre', 'phone' => '0707123456'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'duplicate_prospect')
            ->assertJsonCount(1, 'duplicates');

        $this->postJson('/api/v1/prospects/check-duplicates', ['phone' => '+225 07 07 12 34 56'])
            ->assertOk()->assertJsonPath('has_duplicates', true);
    }

    public function test_same_phone_is_allowed_for_another_owner(): void
    {
        $other = $this->makeUser();
        Prospect::factory()->for($other)->create(['phone' => '0707123456', 'phone_normalized' => '+2250707123456']);

        $this->actingAsRole();
        $this->postJson('/api/v1/prospects', ['first_name' => 'Moi', 'phone' => '0707123456'])->assertCreated();
    }

    public function test_users_only_see_their_own_prospects(): void
    {
        $alice = $this->makeUser();
        $bob = $this->makeUser();
        Prospect::factory()->count(3)->for($alice)->create();
        $bobsProspect = Prospect::factory()->for($bob)->create();

        Sanctum::actingAs($alice);
        $this->getJson('/api/v1/prospects')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson("/api/v1/prospects/{$bobsProspect->id}")->assertForbidden();
        $this->patchJson("/api/v1/prospects/{$bobsProspect->id}", ['city' => 'X'])->assertForbidden();
    }

    public function test_sales_manager_sees_team_but_cannot_edit_it(): void
    {
        $manager = $this->makeUser(Role::SalesManager);
        $rep = $this->makeUser(Role::SalesRep, ['manager_id' => $manager->id]);
        $outsider = $this->makeUser(Role::SalesRep);
        $repProspect = Prospect::factory()->for($rep)->create();
        Prospect::factory()->for($outsider)->create();

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/prospects')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/prospects/{$repProspect->id}")->assertOk();
        $this->patchJson("/api/v1/prospects/{$repProspect->id}", ['city' => 'X'])->assertForbidden();
    }

    public function test_moving_stage_records_history(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'new']);

        $this->patchJson("/api/v1/prospects/{$prospect->id}/stage", ['stage' => 'interested'])
            ->assertOk()->assertJsonPath('data.stage.value', 'interested');

        $this->assertDatabaseHas('prospect_interactions', [
            'prospect_id' => $prospect->id, 'type' => 'stage_change',
        ]);
    }

    public function test_lost_stage_requires_reason_and_suspends_reminders(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'presentation']);
        $reminder = ProspectReminder::create(['prospect_id' => $prospect->id, 'user_id' => $user->id, 'due_at' => now()->addDay()]);

        $this->patchJson("/api/v1/prospects/{$prospect->id}/stage", ['stage' => 'lost'])
            ->assertUnprocessable()->assertJsonValidationErrors('lost_reason');

        $this->patchJson("/api/v1/prospects/{$prospect->id}/stage", ['stage' => 'lost', 'lost_reason' => 'Budget'])
            ->assertOk();

        $this->assertSame(ReminderStatus::Suspended, $reminder->fresh()->status);
    }

    public function test_opt_out_blocks_contact_and_suspends_reminders(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'interested']);
        $reminder = ProspectReminder::create(['prospect_id' => $prospect->id, 'user_id' => $user->id, 'due_at' => now()->addDay()]);

        $this->postJson("/api/v1/prospects/{$prospect->id}/opt-out")
            ->assertOk()
            ->assertJsonPath('data.do_not_contact', true)
            ->assertJsonPath('data.is_contactable', false);

        $this->assertSame(ReminderStatus::Suspended, $reminder->fresh()->status);
        $this->getJson('/api/v1/prospects?contactable=1')->assertJsonCount(0, 'data');
    }

    public function test_interaction_updates_last_contacted_at(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['last_contacted_at' => null]);

        $this->postJson("/api/v1/prospects/{$prospect->id}/interactions", ['type' => 'call', 'summary' => 'Appel de découverte'])
            ->assertCreated();

        $this->assertNotNull($prospect->fresh()->last_contacted_at);
        $this->postJson("/api/v1/prospects/{$prospect->id}/interactions", ['type' => 'stage_change'])
            ->assertUnprocessable();
    }

    public function test_archive_restore_and_erase(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create();

        $this->deleteJson("/api/v1/prospects/{$prospect->id}")->assertOk();
        $this->assertSoftDeleted($prospect);
        $this->postJson("/api/v1/prospects/{$prospect->id}/restore")->assertOk();
        $this->deleteJson("/api/v1/prospects/{$prospect->id}/erase")->assertOk();
        $this->assertDatabaseMissing('prospects', ['id' => $prospect->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'prospect.erased']);
    }

    public function test_pipeline_groups_prospects_by_stage(): void
    {
        $user = $this->actingAsRole();
        Prospect::factory()->count(2)->for($user)->create(['stage' => 'negotiation']);

        $response = $this->getJson('/api/v1/prospects/pipeline')->assertOk()->assertJsonCount(9, 'data');
        $negotiation = collect($response->json('data'))->firstWhere('stage.value', 'negotiation');
        $this->assertSame(2, $negotiation['total']);
    }

    public function test_filters_and_search(): void
    {
        $user = $this->actingAsRole();
        Prospect::factory()->for($user)->create(['first_name' => 'Mariam', 'city' => 'Bouaké']);
        Prospect::factory()->count(3)->for($user)->create(['city' => 'Abidjan']);

        $this->getJson('/api/v1/prospects?search=Mariam')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/prospects?city=Abidjan')->assertJsonCount(3, 'data');
    }
}
