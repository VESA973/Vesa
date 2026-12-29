<?php

namespace Tests\Feature;

use App\Filament\Resources\Projects\Pages\CreateProject;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_portfolio_shows_only_published_projects(): void
    {
        $published = Project::factory()->create(['title' => 'Borne de commande']);
        $draft = Project::factory()->draft()->create(['title' => 'Projet brouillon']);

        $this->get('/realisations')
            ->assertOk()
            ->assertSee($published->title)
            ->assertDontSee($draft->title);
    }

    public function test_portfolio_shows_empty_state_without_projects(): void
    {
        $this->get('/realisations')->assertOk()->assertSee('Nos réalisations arrivent très bientôt.');
    }

    public function test_portfolio_filters_by_category(): void
    {
        Project::factory()->create(['title' => 'Site association', 'category' => 'vitrine']);
        Project::factory()->create(['title' => 'Boutique en ligne', 'category' => 'ecommerce']);

        $this->get('/realisations?categorie=ecommerce')
            ->assertOk()
            ->assertSee('Boutique en ligne')
            ->assertDontSee('Site association');
    }

    public function test_portfolio_shows_four_projects_per_page(): void
    {
        foreach (range(1, 5) as $position) {
            Project::factory()->create(['title' => "Projet numéro {$position}", 'sort_order' => $position]);
        }

        $this->get('/realisations')
            ->assertOk()
            ->assertSee('Projet numéro 4')
            ->assertDontSee('Projet numéro 5')
            ->assertSee('Suivant');

        $this->get('/realisations?page=2')
            ->assertOk()
            ->assertSee('Projet numéro 5')
            ->assertDontSee('Projet numéro 1')
            ->assertSee('data-count="5"', false);
    }

    public function test_portfolio_shows_stats_and_client_logos(): void
    {
        foreach (['Client A', 'Client B', 'Client C'] as $client) {
            Project::factory()->create(['client' => $client, 'client_logo' => 'clients/'.str($client)->slug().'.png']);
        }

        $this->get('/realisations')
            ->assertOk()
            ->assertSee('data-count="3"', false)
            ->assertSee('clients/client-a.png', false);
    }

    public function test_unknown_category_is_rejected(): void
    {
        $this->get('/realisations?categorie=inconnue')->assertRedirect();
    }

    public function test_published_project_page_shows_case_study(): void
    {
        $project = Project::factory()->create(['challenge' => 'Un besoin précis', 'solution' => 'Une solution claire']);

        $this->get("/realisations/{$project->slug}")
            ->assertOk()
            ->assertSee($project->title)
            ->assertSee('Un besoin précis')
            ->assertSee('Une solution claire');
    }

    public function test_draft_project_page_is_not_found(): void
    {
        $project = Project::factory()->draft()->create();

        $this->get("/realisations/{$project->slug}")->assertNotFound();
    }

    public function test_admin_lists_projects(): void
    {
        $project = Project::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get('/admin/projects')
            ->assertOk()
            ->assertSee($project->title);

        $this->actingAs(User::factory()->create())
            ->get('/admin/projects/create')
            ->assertOk();
    }

    public function test_creating_a_project_with_a_link_captures_the_site(): void
    {
        Storage::fake('public');
        Http::fake(['api.microlink.io/*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg'])]);
        $this->actingAs(User::factory()->create());

        Livewire::test(CreateProject::class)
            ->fillForm(['title' => 'Radio', 'slug' => 'radio', 'category' => 'vitrine', 'excerpt' => 'Une radio.', 'url' => 'https://example.com', 'is_published' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $project = Project::query()->sole();
        Storage::disk('public')->assertExists($project->screenshot);
        Http::assertSent(fn ($request): bool => $request['url'] === 'https://example.com');
        $html = $this->get('/realisations')->assertSee($project->screenshot, false)->getContent();
        $this->assertMatchesRegularExpression('#<a href="https://example\.com"\s+target="_blank" rel="noopener"\s+data-tilt#', $html);
    }

    public function test_changing_the_link_replaces_the_capture_but_other_edits_do_not(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('projects/captures/old.jpg', 'old');
        Http::fake(['api.microlink.io/*' => Http::response('jpeg-bytes', 200, ['Content-Type' => 'image/jpeg'])]);
        $project = Project::factory()->create(['url' => 'https://old.example', 'screenshot' => 'projects/captures/old.jpg']);
        $this->actingAs(User::factory()->create());

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm(['title' => 'Nouveau titre'])->call('save')->assertHasNoFormErrors();
        Http::assertNothingSent();

        Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
            ->fillForm(['url' => 'https://new.example'])->call('save')->assertHasNoFormErrors();
        Storage::disk('public')->assertMissing('projects/captures/old.jpg');
        Storage::disk('public')->assertExists($project->refresh()->screenshot);
    }

    public function test_failed_recapture_keeps_the_current_capture(): void
    {
        Storage::fake('public');
        $project = Project::factory()->create(['url' => 'https://example.com', 'screenshot' => 'projects/captures/old.jpg']);
        $this->actingAs(User::factory()->create());

        foreach ([fn () => Http::response(['status' => 'fail'], 429), fn () => throw new ConnectionException('timeout')] as $answer) {
            Http::swap(new HttpFactory);
            Http::fake($answer);
            Livewire::test(EditProject::class, ['record' => $project->getRouteKey()])
                ->callAction('capture')
                ->assertNotified('La capture du site a échoué');
            $this->assertSame('projects/captures/old.jpg', $project->refresh()->screenshot);
        }
    }

    public function test_project_without_link_keeps_its_image_and_opens_the_case_study(): void
    {
        $project = Project::factory()->create(['cover_image' => 'projects/cover.webp']);

        $html = $this->get('/realisations')->assertSee('projects/cover.webp', false)->getContent();
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('projects.show', $project), '#').'"\s+data-tilt#', $html);
    }
}
