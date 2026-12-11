<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Support\Roles;

it('shows the login screen and signs a user in', function () {
    $user = $this->userWithRole(Roles::SALES_USER, ['email' => 'sales@company.test']);

    $this->get($this->tenantUrl('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->where('app.dir', 'rtl')
            ->where('tenant.id', $this->tenant->id));

    $this->post($this->tenantUrl('login'), ['email' => 'sales@company.test', 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->post($this->tenantUrl('login'), ['email' => 'sales@company.test', 'password' => 'password'])
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
});

it('does not sign in deactivated users', function () {
    $this->userWithRole(Roles::SALES_USER, ['email' => 'old@company.test', 'is_active' => false]);

    $this->post($this->tenantUrl('login'), ['email' => 'old@company.test', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('sends guests to the login screen', function () {
    $this->get($this->tenantUrl('app'))->assertRedirect('/login');
});

it('builds the menu and home cards from what the user may read', function () {
    $user = $this->userWithRole(Roles::SALES_USER);

    $this->actingAs($user)
        ->get($this->tenantUrl('app'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Workspace/Home')
            ->where('menu.0.href', '/app/sales')
            ->where('menu.0.items.0.href', '/app/lead')
            ->where('number_cards.0.label', 'عميل محتمل')
            ->where('number_cards.0.count', 0));

    $this->actingAs($user)
        ->get($this->tenantUrl('app/sales'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Workspace/Home')
            ->where('workspace.key', 'sales')
            ->where('number_cards.0.label', 'عميل محتمل')
            ->where('number_cards.1.label', 'صفقة'));
});

it('renders the generated list and form screens', function () {
    $user = $this->userWithRole(Roles::SALES_MANAGER);

    $this->actingAs($user)
        ->get($this->tenantUrl('app/lead'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('DocType/List')
            ->where('schema.name', 'Lead')
            ->where('schema.label', 'عميل محتمل')
            ->where('schema.abilities.create', true)
            ->has('records.data', 0));

    $this->actingAs($user)
        ->get($this->tenantUrl('app/lead/new'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('DocType/Form')
            ->where('record', null)
            ->where('schema.layout.0.label', 'البيانات الأساسية'));

    $response = $this->actingAs($user)
        ->post($this->tenantUrl('app/lead'), ['full_name' => 'سارة', 'status' => 'new'])
        ->assertRedirect();

    $this->actingAs($user)
        ->get($response->headers->get('Location'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('DocType/Form')
            ->where('record.title', 'سارة')
            ->where('history.0.event', 'created'));
});

it('locks the owner field for users who may only edit their own records', function () {
    $user = $this->userWithRole(Roles::SALES_USER);

    $this->actingAs($user)
        ->get($this->tenantUrl('app/lead/new'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('schema.abilities.delete', false)
            ->where('schema.fields.6.name', 'owner_id')
            ->where('schema.fields.6.read_only', true));
});
