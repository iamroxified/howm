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
            $table->boolean('regional_licensing_enabled')->default(true);
            $table->unsignedInteger('max_devices')->default(3);
            $table->unsignedInteger('max_simultaneous_sessions')->default(2);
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
        ])->assertRedirect(route('admin.books.edit', 1))
            ->assertSessionHas('success', 'Book created successfully. Review its details and regional licensing settings below.');

        $book = Book::firstOrFail();
        $this->assertSame(5000.0, (float) $book->bk_amount);
        $this->assertSame('NGN', $book->nigerian_price_currency);
        $this->assertSame(12.5, (float) $book->international_price);
        $this->assertSame('USD', $book->international_price_currency);
    }

    public function test_admin_sees_a_success_message_after_updating_a_book(): void
    {
        $this->actingAs($this->admin());
        $book = Book::create([
            'bk_title' => 'Original title',
            'bk_amount' => 5000,
            'nigerian_price_currency' => 'NGN',
            'international_price' => 12.50,
            'international_price_currency' => 'USD',
            'bk_stat' => true,
        ]);

        $this->put(route('admin.books.update', $book), [
            'bk_title' => 'Updated title',
            'bk_desc' => 'Updated description',
            'bk_amount' => '5500',
            'bk_stat' => '1',
        ])->assertRedirect(route('admin.books.edit', $book))
            ->assertSessionHas('success', 'Book details updated successfully.');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'bk_title' => 'Updated title',
        ]);
    }

    public function test_book_edit_form_preserves_input_and_reports_validation_errors(): void
    {
        $this->actingAs($this->admin());
        $book = Book::create([
            'bk_title' => 'Original title',
            'bk_amount' => 5000,
            'nigerian_price_currency' => 'NGN',
            'international_price' => 12.50,
            'international_price_currency' => 'USD',
            'bk_stat' => true,
        ]);

        $this->from(route('admin.books.edit', $book))
            ->put(route('admin.books.update', $book), [
                'bk_title' => '',
                'bk_desc' => 'Draft description',
                'bk_amount' => '5000',
                'bk_stat' => '1',
            ])
            ->assertRedirect(route('admin.books.edit', $book))
            ->assertSessionHasErrors('bk_title');

        $this->get(route('admin.books.edit', $book))
            ->assertOk()
            ->assertSee('Please check the form and correct the following:')
            ->assertSee('Draft description')
            ->assertSee('The bk title field is required.');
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
