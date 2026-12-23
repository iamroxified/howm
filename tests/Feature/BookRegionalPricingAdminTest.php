<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookRegionalPricingAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('books');
        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('bk_title');
            $table->text('bk_desc')->nullable();
            $table->decimal('bk_amount', 10, 2)->nullable();
            $table->string('nigerian_price_currency', 3)->default('NGN');
            $table->decimal('international_price', 10, 2)->nullable();
            $table->string('international_price_currency', 3)->default('USD');
            $table->string('bk_img')->nullable();
            $table->string('bk_link')->nullable();
            $table->string('private_file')->nullable();
            $table->boolean('bk_stat')->default(true);
            $table->timestamps();
        });

        Schema::create('ministry', function (Blueprint $table) {
            $table->id();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ministry');
        Schema::dropIfExists('books');

        parent::tearDown();
    }

    public function test_admin_can_upload_a_book_with_distinct_regional_prices(): void
    {
        $this->actingAs($this->admin());

        $this->get(route('admin.books.create'))
            ->assertOk()
            ->assertSee('Nigeria price')
            ->assertSee('International price');

        $this->post(route('admin.books.store'), [
            'bk_title' => 'Regional pricing book',
            'bk_amount' => '5000',
            'nigerian_price_currency' => 'ngn',
            'international_price' => '12.50',
            'international_price_currency' => 'usd',
            'bk_stat' => '1',
        ])->assertRedirect(route('admin.books.index'));

        $book = Book::firstOrFail();
        $this->assertSame(5000.0, (float) $book->bk_amount);
        $this->assertSame('NGN', $book->nigerian_price_currency);
        $this->assertSame(12.5, (float) $book->international_price);
        $this->assertSame('USD', $book->international_price_currency);
    }

    public function test_admin_cannot_create_a_book_with_a_negative_regional_price(): void
    {
        $this->actingAs($this->admin());

        $this->from(route('admin.books.create'))
            ->post(route('admin.books.store'), [
                'bk_title' => 'Invalid price book',
                'bk_amount' => '-1',
                'nigerian_price_currency' => 'NGN',
                'international_price_currency' => 'USD',
                'bk_stat' => '1',
            ])
            ->assertRedirect(route('admin.books.create'))
            ->assertSessionHasErrors('bk_amount');

        $this->assertDatabaseCount('books', 0);
    }

    private function admin(): User
    {
        $user = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'username' => 'book-admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $user->id = 1;
        $user->exists = true;

        return $user;
    }
}
