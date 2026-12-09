<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function helpUserWithRole(?string $role): User
{
    $user = User::factory()->create();

    if ($role !== null) {
        $user->roles()->attach(Role::where('name', $role)->firstOrFail());
    }

    return $user;
}

function helpMainContent(string $html): string
{
    $start = strpos($html, 'id="main-content"');
    $end = strpos($html, '</main>', (int) $start);

    return ($start === false || $end === false) ? $html : substr($html, (int) $start, $end - (int) $start);
}

test('guests are redirected to login for help and documentation', function () {
    $this->get(route('help.index'))->assertRedirect(route('login'));
    $this->get(route('help.documentation.index'))->assertRedirect(route('login'));
    $this->get(route('help.documentation.show', 'user-manual'))->assertRedirect(route('login'));
    $this->get(route('help.documentation.show', 'administrator-guide'))->assertRedirect(route('login'));
});

test('help page renders for a verified user with searchable item and section markup', function () {
    $user = helpUserWithRole('reviewer');

    $response = $this->actingAs($user)->get(route('help.index'));

    $response->assertStatus(200)
        ->assertSee('Help Center')
        ->assertSee('Getting Started')
        ->assertSee('Feature Guides')
        ->assertSee('Documentation')
        ->assertSee('id="helpSearch"', false)
        ->assertSee('type="search"', false)
        ->assertSee('aria-live="polite"', false)
        ->assertSee('id="helpSearchStatus"', false)
        ->assertSee('data-help-search-input', false)
        ->assertSee('id="helpSearchNoResults"', false)
        ->assertSee('data-help-no-results', false)
        ->assertSee('No help topics match your search')
        ->assertSee('data-help-clear', false)
        ->assertDontSee('help-topic', false);

    $main = helpMainContent($response->getContent());
    expect(substr_count($main, 'data-help-section'))->toBeGreaterThan(0)
        ->and(substr_count($main, 'data-help-item'))->toBeGreaterThan(20);
});

test('searchable count announced on the page matches the number of rendered items', function () {
    $user = helpUserWithRole('system_admin');

    $main = helpMainContent($this->actingAs($user)->get(route('help.index'))->assertStatus(200)->getContent());

    expect(preg_match('/(\d+) help topics available\./', $main, $matches))->toBe(1);
    expect((int) $matches[1])->toBe(substr_count($main, 'data-help-item'));
});

test('authorized users see direct links to every feature guide module', function () {
    $user = helpUserWithRole('system_admin');

    $response = $this->actingAs($user)->get(route('help.index'))->assertStatus(200);
    $main = helpMainContent($response->getContent());

    foreach ([
        'exam-rooms.index',
        'exam-sessions.index',
        'camera-sources.index',
        'video-assets.index',
        'analysis-jobs.index',
        'detection-events.index',
        'incidents.index',
        'evidence.index',
        'live.index',
        'reports.index',
        'metrics.index',
        'trash.index',
    ] as $routeName) {
        expect(Route::has($routeName))->toBeTrue("Route {$routeName} must exist for the help link");
        expect($main)->toContain('href="'.route($routeName).'"');
    }
});

test('users without the required role do not see restricted module links in help content', function () {
    $nobody = helpUserWithRole(null);

    $main = helpMainContent($this->actingAs($nobody)->get(route('help.index'))->assertStatus(200)->getContent());

    foreach (['video-assets.index', 'analysis-jobs.index', 'evidence.index', 'live.index', 'reports.index', 'trash.index'] as $routeName) {
        expect($main)->not->toContain('href="'.route($routeName).'"');
    }

    expect($main)->not->toContain('Administrator Guide');
    expect($main)->toContain('Not available for your current role');
});

test('reviewer sees operational modules but not administrator-only trash', function () {
    $reviewer = helpUserWithRole('reviewer');

    $main = helpMainContent($this->actingAs($reviewer)->get(route('help.index'))->assertStatus(200)->getContent());

    expect($main)->toContain('href="'.route('video-assets.index').'"')
        ->and($main)->toContain('href="'.route('analysis-jobs.index').'"')
        ->and($main)->toContain('href="'.route('live.index').'"')
        ->and($main)->toContain('href="'.route('reports.index').'"')
        ->and($main)->not->toContain('href="'.route('trash.index').'"');
});

test('unauthorized users receive fewer searchable items than authorized users', function () {
    $adminMain = helpMainContent($this->actingAs(helpUserWithRole('system_admin'))->get(route('help.index'))->assertStatus(200)->getContent());
    $nobodyMain = helpMainContent($this->actingAs(helpUserWithRole(null))->get(route('help.index'))->assertStatus(200)->getContent());

    expect(substr_count($nobodyMain, 'data-help-item'))
        ->toBeLessThan(substr_count($adminMain, 'data-help-item'));
});

test('getting started steps include permissions, common problems and direct links', function () {
    $user = helpUserWithRole('exam_admin');

    $this->actingAs($user)->get(route('help.index'))
        ->assertStatus(200)
        ->assertSee('Create an exam room')
        ->assertSee('Upload the examination video')
        ->assertSee('Monitor processing and read failures')
        ->assertSee('Required permission:')
        ->assertSee('Common problem:')
        ->assertSee('href="'.route('exam-rooms.index').'"', false)
        ->assertSee('href="'.route('video-assets.index').'"', false);
});

test('faq covers required topics with bootstrap accordion structure', function () {
    $user = helpUserWithRole('exam_admin');

    $response = $this->actingAs($user)->get(route('help.index'))->assertStatus(200);
    $main = helpMainContent($response->getContent());

    foreach ([
        'Why did my analysis job fail?',
        'What is the Remote Job ID',
        'How does event grouping into incidents work?',
        'What does evidence quality mean?',
        'How is review priority decided?',
        'Why is B4 Possible Seat Departure experimental?',
        'How does live monitoring work',
        'Can I restore deleted records from Trash?',
        'Where do I get the report for a job?',
    ] as $question) {
        $response->assertSee($question);
    }

    $response->assertSee('id="helpFaq"', false)
        ->assertSee('data-bs-parent="#helpFaq"', false)
        ->assertSee('data-bs-toggle="collapse"', false)
        ->assertSee('aria-controls="faqCollapse0"', false)
        ->assertSee('aria-labelledby="faqHeading0"', false);

    expect(substr_count($main, 'data-bs-target="#faqCollapse'))->toBeGreaterThanOrEqual(9)
        ->and(substr_count($main, 'data-bs-target="#faqCollapse'))->toBe(substr_count($main, 'id="faqCollapse'));
});

test('documentation index lists guides according to authorization', function () {
    $reviewer = helpUserWithRole('reviewer');
    $reviewerMain = helpMainContent($this->actingAs($reviewer)->get(route('help.documentation.index'))->assertStatus(200)->getContent());

    expect($reviewerMain)->toContain('href="'.route('help.documentation.show', 'user-manual').'"')
        ->and($reviewerMain)->toContain('href="'.route('help.documentation.show', 'troubleshooting-guide').'"')
        ->and($reviewerMain)->not->toContain('href="'.route('help.documentation.show', 'administrator-guide').'"')
        ->and($reviewerMain)->not->toContain('Administrator Guide');

    $adminMain = helpMainContent($this->actingAs(helpUserWithRole('system_admin'))->get(route('help.documentation.index'))->assertStatus(200)->getContent());

    expect($adminMain)->toContain('href="'.route('help.documentation.show', 'administrator-guide').'"');
});

test('documentation pages enforce allowlist and administrator restriction', function () {
    $reviewer = helpUserWithRole('reviewer');

    $this->actingAs($reviewer)->get(route('help.documentation.show', 'user-manual'))
        ->assertStatus(200)->assertSee('User Manual')->assertSee('Recorded-video workflow');
    $this->actingAs($reviewer)->get(route('help.documentation.show', 'troubleshooting-guide'))
        ->assertStatus(200)->assertSee('Troubleshooting Guide');
    $this->actingAs($reviewer)->get(route('help.documentation.show', 'administrator-guide'))
        ->assertStatus(403);

    foreach (['system_admin', 'exam_admin'] as $role) {
        $this->actingAs(helpUserWithRole($role))->get(route('help.documentation.show', 'administrator-guide'))
            ->assertStatus(200)->assertSee('Administrator Guide')->assertSee('Roles at a glance');
    }

    $this->actingAs(helpUserWithRole('system_admin'))->get(route('help.documentation.show', 'not-a-real-guide'))
        ->assertStatus(404);
});

test('documentation is served from authenticated help routes not public paths', function () {
    expect(route('help.documentation.show', 'user-manual'))->toContain('/help/documentation/user-manual');

    $route = Route::getRoutes()->getByName('help.documentation.show');
    expect($route->gatherMiddleware())->toContain('web')
        ->and($route->gatherMiddleware())->toContain('auth');

    $this->get('/help/documentation/user-manual')->assertRedirect(route('login'));
});
