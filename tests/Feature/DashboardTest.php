<?php

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated staff can visit the dashboard', function () {
    $user = superAdminConDobleFactor();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});
