<?php

use App\Filament\Pages\WorkspaceBilling;
use App\Filament\Pages\WorkspaceLocked;
use App\Filament\Resources\Admins\AdminResource;
use App\Filament\Resources\Assignments\AssignmentResource;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Assignment;
use App\Models\Course;
use App\Models\User;
use App\Models\Workspace;
use App\Support\StudentPageRegistry;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

function createSuperAdminForPageAccess(): User
{
    $superAdmin = User::factory()->admin()->create([
        'is_super_admin' => true,
        'email_verified_at' => now(),
    ]);

    $workspace = Workspace::query()->first();
    if ($workspace && ! $superAdmin->current_workspace_id) {
        $superAdmin->forceFill(['current_workspace_id' => $workspace->id])->save();
    }

    return $superAdmin;
}

it('allows a superadmin to open every Filament admin resource index, create page, and custom page under enforced CSP', function () {
    config(['security.csp_mode' => 'enforce']);

    $superAdmin = createSuperAdminForPageAccess();
    $this->actingAs($superAdmin);

    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    foreach ($panel->getResources() as $resourceClass) {
        $pages = $resourceClass::getPages();

        if (isset($pages['index'])) {
            $indexPath = parse_url($resourceClass::getUrl('index'), PHP_URL_PATH);
            $this->get($indexPath)->assertOk();
        }

        if (isset($pages['create'])) {
            $createPath = parse_url($resourceClass::getUrl('create'), PHP_URL_PATH);
            $this->get($createPath)->assertOk();
        }
    }

    foreach ($panel->getPages() as $pageClass) {
        $pagePath = parse_url($pageClass::getUrl(), PHP_URL_PATH);

        if (in_array($pageClass, [WorkspaceBilling::class, WorkspaceLocked::class], true)) {
            $this->get($pagePath)->assertForbidden();

            continue;
        }

        $this->get($pagePath)->assertOk();
    }
});

it('allows a superadmin to open view and edit pages for Users, Assignments, Courses, and Admins', function () {
    config(['security.csp_mode' => 'enforce']);

    $superAdmin = createSuperAdminForPageAccess();
    $student = User::factory()->create([
        'is_admin' => false,
        'is_super_admin' => false,
        'current_workspace_id' => $superAdmin->current_workspace_id,
    ]);
    $assignment = Assignment::query()->create([
        'title' => 'Sample Assignment',
        'description' => 'Check edit page',
        'status' => 'published',
        'workspace_id' => $superAdmin->current_workspace_id,
    ]);
    $course = Course::query()->create([
        'name' => 'Sample Course',
        'description' => 'Check course edit page',
        'total_lessons' => 0,
        'workspace_id' => $superAdmin->current_workspace_id,
    ]);

    $this->actingAs($superAdmin);

    $this->get(parse_url(UserResource::getUrl('view', ['record' => $student]), PHP_URL_PATH))->assertOk();
    $this->get(parse_url(UserResource::getUrl('edit', ['record' => $student]), PHP_URL_PATH))->assertOk();
    $this->get(parse_url(AssignmentResource::getUrl('edit', ['record' => $assignment]), PHP_URL_PATH))->assertOk();
    $this->get(parse_url(CourseResource::getUrl('edit', ['record' => $course]), PHP_URL_PATH))->assertOk();
    $this->get(parse_url(AdminResource::getUrl('edit', ['record' => $superAdmin]), PHP_URL_PATH))->assertOk();
});

it('allows Filament/Livewire script directives on admin routes while keeping strict nonce CSP on public and student routes', function () {
    config(['security.csp_mode' => 'enforce']);

    $superAdmin = createSuperAdminForPageAccess();
    $this->actingAs($superAdmin);

    $adminUsersCsp = $this->get('/admin/users')
        ->assertOk()
        ->headers->get('Content-Security-Policy');
    expect($adminUsersCsp)
        ->toContain("script-src 'self' 'unsafe-inline' 'unsafe-eval' https://js.pusher.com")
        ->not->toContain("'nonce-");

    $adminAssignmentsCsp = $this->get('/admin/assignments')
        ->assertOk()
        ->headers->get('Content-Security-Policy');
    expect($adminAssignmentsCsp)
        ->toContain("script-src 'self' 'unsafe-inline' 'unsafe-eval' https://js.pusher.com");

    $homeCsp = $this->get('/')
        ->assertOk()
        ->headers->get('Content-Security-Policy');
    expect($homeCsp)
        ->toMatch("/script-src 'self' 'nonce-[^']+' https:\/\/js\.pusher\.com;/")
        ->not->toContain("'unsafe-eval'");

    $studentAssignmentsCsp = $this->get('/assignments')
        ->assertOk()
        ->headers->get('Content-Security-Policy');
    expect($studentAssignmentsCsp)
        ->toMatch("/script-src 'self' 'nonce-[^']+' https:\/\/js\.pusher\.com;/")
        ->not->toContain("'unsafe-eval'");
});

it('authorizes UserPolicy resource actions and student assignments access for superadmins even when disabled', function () {
    $superAdmin = createSuperAdminForPageAccess();
    $student = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
    $otherAdmin = User::factory()->admin()->create(['is_super_admin' => false]);

    expect(Gate::forUser($superAdmin)->allows('viewAny', User::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('create', User::class))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('view', $student))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('update', $student))->toBeTrue()
        ->and(Gate::forUser($superAdmin)->allows('delete', $student))->toBeTrue()
        ->and(Gate::forUser($otherAdmin)->allows('view', $student))->toBeTrue()
        ->and(Gate::forUser($otherAdmin)->allows('update', $superAdmin))->toBeFalse();

    $controls = StudentPageRegistry::controls();
    $controls['assignments'] = ['mode' => StudentPageRegistry::MODE_DISABLED, 'message' => 'Temporarily disabled'];
    StudentPageRegistry::setControls($controls);

    $this->actingAs($superAdmin)
        ->get('/assignments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Assignments'));
});
