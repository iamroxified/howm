<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookOwnershipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('bk_title');
            $table->decimal('bk_amount', 8, 2)->nullable();
        });

        Schema::create('book_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id');
            $table->foreignId('user_id')->nullable();
            $table->string('status');
            $table->timestamp('revoked_at')->nullable();
        });

        DB::table('books')->insert([
            'id' => 4,
            'bk_title' => 'Purchased book',
            'bk_amount' => 5000,
        ]);
        DB::table('book_orders')->insert([
            'book_id' => 4,
            'user_id' => 12,
            'status' => 'success',
            'revoked_at' => null,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('book_orders');
        Schema::dropIfExists('books');

        parent::tearDown();
    }

    public function test_customer_with_a_verified_success_purchase_is_sent_to_the_reader_and_cannot_pay_again(): void
    {
        $user = new User(['email' => 'reader@example.com']);
        $user->setAttribute('id', 12);
        $this->actingAs($user);

        $this->get('/bookstore/4/checkout')
            ->assertRedirect(route('books.reader', 4));

        $this->post('/pay', [
            'book_id' => 4,
            'quantity' => 1,
            'purchase_country' => 'Nigeria',
        ])->assertRedirect(route('books.reader', 4));

        $this->assertTrue(Book::findOrFail(4)->hasActivePurchaseFor(12));
    }
}
