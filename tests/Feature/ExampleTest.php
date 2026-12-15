<?php

test('the home page sends visitors to sign in', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});
