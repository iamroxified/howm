<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class CustomerPurchaseAccessTest extends TestCase
{
    public function test_guest_checkout_redirects_to_login_and_remembers_the_book(): void
    {
        $response = $this->get('/bookstore/4/checkout');

        $response->assertRedirect(route('login'));
        $this->assertSame(url('/bookstore/4/checkout'), session('url.intended'));
    }

    public function test_guest_download_page_requires_login_and_remembers_intended_destination(): void
    {
        $response = $this->get('/my-downloads');

        $response->assertRedirect(route('login'));
        $this->assertSame(url('/my-downloads'), session('url.intended'));
    }

    public function test_guest_cannot_submit_payment_directly(): void
    {
        $this->post('/pay')->assertRedirect(route('login'));
    }

    public function test_sign_out_redirects_to_the_bookstore_and_clears_authentication(): void
    {
        $user = new User(['email' => 'customer@example.com']);

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('books.index'));

        $this->assertGuest();
    }
}
