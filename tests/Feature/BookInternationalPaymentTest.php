<?php

namespace Tests\Feature;

use App\Mail\SendBook;
use App\Models\Book;
use App\Models\BookOrder;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BookInternationalPaymentTest extends TestCase
{
    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('book_orders');
        Schema::dropIfExists('books');

        Schema::create('books', function (Blueprint $table) {
            $table->id();
            $table->string('bk_title');
            $table->decimal('bk_amount', 10, 2)->nullable();
            $table->string('nigerian_price_currency', 3)->default('NGN');
            $table->decimal('international_price', 10, 2)->nullable();
            $table->string('international_price_currency', 3)->default('USD');
            $table->string('bk_img')->nullable();
            $table->boolean('bk_stat')->default(true);
            $table->timestamps();
        });

        Schema::create('book_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name')->nullable();
            $table->string('full_name');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->string('location')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('amount', 10, 2);
            $table->string('status')->default('pending');
            $table->string('payment_provider')->default('paystack');
            $table->string('paystack_reference')->nullable();
            $table->string('provider_reference')->nullable();
            $table->string('purchase_country')->nullable();
            $table->string('transaction_currency', 3)->default('NGN');
            $table->string('license_region')->default('nigerian');
            $table->string('order_reference')->nullable()->unique();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ministry', function (Blueprint $table) {
            $table->id();
        });

        $this->book = Book::create([
            'bk_title' => 'International Book',
            'bk_amount' => 5000,
            'nigerian_price_currency' => 'NGN',
            'international_price' => 12.50,
            'international_price_currency' => 'USD',
            'bk_stat' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ministry');
        Schema::dropIfExists('book_orders');
        Schema::dropIfExists('books');

        parent::tearDown();
    }

    public function test_international_checkout_initializes_a_stripe_session_and_verifies_it_before_access(): void
    {
        config(['services.stripe.secret' => 'stripe-test-secret']);
        Mail::fake();
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_session123',
                'url' => 'https://checkout.stripe.test/session123',
            ]),
        ]);

        $this->actingAs($this->customer())
            ->post(route('pay'), [
                'book_id' => $this->book->id,
                'quantity' => 2,
                'purchase_country' => 'United States',
                'payment_provider' => 'stripe',
            ])
            ->assertRedirect('https://checkout.stripe.test/session123');

        $order = BookOrder::firstOrFail();
        $this->assertSame('stripe', $order->payment_provider);
        $this->assertSame('cs_test_session123', $order->provider_reference);
        $this->assertSame('pending', $order->status);
        $this->assertSame(25.0, (float) $order->amount);

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
            && data_get($request->data(), 'line_items.0.price_data.unit_amount') === 1250
            && data_get($request->data(), 'line_items.0.price_data.currency') === 'usd');

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_test_session123' => Http::response([
                'id' => 'cs_test_session123',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $order->id,
                'metadata' => ['book_order_id' => (string) $order->id],
                'amount_total' => 2500,
                'currency' => 'usd',
            ]),
        ]);

        $this->get(route('payment.stripe.callback', ['session_id' => 'cs_test_session123']))
            ->assertOk()
            ->assertSee('International Book');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);
        Mail::assertSent(SendBook::class);
    }

    public function test_checkout_displays_configured_payment_methods_for_the_selected_region(): void
    {
        config([
            'services.paystack.secret_key' => 'paystack-test-secret',
            'services.stripe.secret' => 'stripe-test-secret',
            'services.paypal.client_id' => 'paypal-test-client',
            'services.paypal.client_secret' => 'paypal-test-secret',
        ]);

        $this->actingAs($this->customer())
            ->get(route('books.checkout', $this->book))
            ->assertOk()
            ->assertSee('Paystack')
            ->assertSee('Card (Stripe)')
            ->assertSee('PayPal');
    }

    public function test_paypal_order_is_captured_and_verified_before_access_is_granted(): void
    {
        config([
            'services.paypal.client_id' => 'paypal-test-client',
            'services.paypal.client_secret' => 'paypal-test-secret',
            'services.paypal.base_url' => 'https://api-m.sandbox.paypal.com',
        ]);
        Mail::fake();
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
                'access_token' => 'paypal-test-token',
            ]),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response([
                'id' => 'PAYPALORDER123',
                'links' => [[
                    'rel' => 'approve',
                    'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=PAYPALORDER123',
                ]],
            ], 201),
        ]);

        $this->actingAs($this->customer())
            ->post(route('pay'), [
                'book_id' => $this->book->id,
                'quantity' => 1,
                'purchase_country' => 'Canada',
                'payment_provider' => 'paypal',
            ])
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=PAYPALORDER123');

        $order = BookOrder::firstOrFail();
        $this->assertSame('paypal', $order->payment_provider);
        $this->assertSame('PAYPALORDER123', $order->provider_reference);

        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response([
                'access_token' => 'paypal-test-token',
            ]),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders/PAYPALORDER123/capture' => Http::response([
                'id' => 'PAYPALORDER123',
                'status' => 'COMPLETED',
                'purchase_units' => [[
                    'custom_id' => (string) $order->id,
                    'payments' => [
                        'captures' => [[
                            'status' => 'COMPLETED',
                            'amount' => [
                                'value' => '12.50',
                                'currency_code' => 'USD',
                            ],
                        ]],
                    ],
                ]],
            ], 201),
        ]);

        $this->get(route('payment.paypal.callback', ['token' => 'PAYPALORDER123']))
            ->assertOk()
            ->assertSee('International Book');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);
        Mail::assertSent(SendBook::class);
    }

    public function test_international_provider_cannot_be_used_for_a_nigerian_order(): void
    {
        config(['services.stripe.secret' => 'stripe-test-secret']);

        $this->actingAs($this->customer())
            ->from(route('books.checkout', $this->book))
            ->post(route('pay'), [
                'book_id' => $this->book->id,
                'quantity' => 1,
                'purchase_country' => 'Nigeria',
                'payment_provider' => 'stripe',
            ])
            ->assertRedirect(route('books.checkout', $this->book))
            ->assertSessionHasErrors('payment_provider');

        $this->assertDatabaseCount('book_orders', 0);
    }

    public function test_stripe_callback_does_not_mark_an_order_paid_when_amount_does_not_match(): void
    {
        config(['services.stripe.secret' => 'stripe-test-secret']);
        $order = $this->pendingOrder('stripe', 'cs_test_mismatch');

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_test_mismatch' => Http::response([
                'id' => 'cs_test_mismatch',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $order->id,
                'metadata' => ['book_order_id' => (string) $order->id],
                'amount_total' => 1,
                'currency' => 'usd',
            ]),
        ]);

        $this->get(route('payment.stripe.callback', ['session_id' => 'cs_test_mismatch']))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);
    }

    public function test_nigerian_orders_continue_to_use_paystack(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        Mail::fake();
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.test/book'],
            ]),
        ]);

        $this->actingAs($this->customer())
            ->post(route('pay'), [
                'book_id' => $this->book->id,
                'quantity' => 1,
                'purchase_country' => 'Nigeria',
                'payment_provider' => 'paystack',
            ])
            ->assertRedirect('https://checkout.paystack.test/book');

        $order = BookOrder::firstOrFail();
        $this->assertSame('paystack', $order->payment_provider);
        $this->assertSame($order->paystack_reference, $order->provider_reference);

        Http::fake([
            'https://api.paystack.co/transaction/verify/*' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => $order->paystack_reference,
                    'amount' => 500000,
                    'currency' => 'NGN',
                    'metadata' => ['book_order_id' => $order->id],
                ],
            ]),
        ]);

        $this->get(route('payment.callback', ['reference' => $order->paystack_reference]))
            ->assertOk()
            ->assertSee('International Book');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);
        Mail::assertSent(SendBook::class);
    }

    private function pendingOrder(string $provider, string $providerReference): BookOrder
    {
        return BookOrder::create([
            'book_id' => $this->book->id,
            'user_id' => 12,
            'name' => 'Book Customer',
            'full_name' => 'Book Customer',
            'email' => 'book-customer@example.com',
            'quantity' => 1,
            'amount' => 12.50,
            'status' => 'pending',
            'payment_provider' => $provider,
            'provider_reference' => $providerReference,
            'purchase_country' => 'United States',
            'transaction_currency' => 'USD',
            'license_region' => 'international',
            'order_reference' => 'book_'.\Illuminate\Support\Str::uuid(),
        ]);
    }

    private function customer(): User
    {
        $user = new User([
            'first_name' => 'Book',
            'last_name' => 'Customer',
            'email' => 'book-customer@example.com',
        ]);
        $user->id = 12;
        $user->exists = true;

        return $user;
    }
}
