<?php

test('profile page is displayed', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User');
    expect($user->email)->toBe('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())->toBeNull();
});

test('correct password must be provided to delete account', function () {
    $user = superAdminConDobleFactor();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});

test('al postulante el perfil del starter kit lo lleva a su propio perfil', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)
        ->get(route('profile.edit'))
        ->assertRedirect(route('postulante.perfil.show'));
});

test('el postulante no cambia su nombre ni su correo desde el perfil del starter kit', function () {
    $postulante = crearPostulante();
    $cuenta = $postulante->user;

    $this->actingAs($cuenta)
        ->patch(route('profile.update'), [
            'name' => 'Otro Nombre',
            'email' => 'otro@correo.pe',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('postulante.perfil.show'));

    $cuenta->refresh();

    expect($cuenta->name)->not->toBe('Otro Nombre');
    expect($cuenta->email)->not->toBe('otro@correo.pe');
    expect($cuenta->email_verified_at)->not->toBeNull();
});

test('el postulante no borra su cuenta desde el perfil del starter kit', function () {
    $postulante = crearPostulante();

    $this->actingAs($postulante->user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect(route('postulante.perfil.show'));

    $this->assertAuthenticated();
    expect($postulante->user->fresh())->not->toBeNull();
});
