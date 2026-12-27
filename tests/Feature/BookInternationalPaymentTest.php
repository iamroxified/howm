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
use Illuminate\Support\Facades\Storage;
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
            $table->string('private_file')->nullable();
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
            $table->text('checkout_url')->nullable();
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

        Schema::create('book_access_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('book_id');
            $table->unsignedBigInteger('book_order_id')->nullable();
            $table->string('event');
            $table->string('ip_address', 45)->nullable();
            $table->string('country')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('session_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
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
        Schema::dropIfExists('book_access_logs');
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
            ->assertSee('International Book')
            ->assertSee('Download Book')
            ->assertSee('Read Online');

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
            'status' => 'review',
        ]);
    }

    public function test_verified_callback_does_not_process_a_second_paid_order_for_the_same_book(): void
    {
        config(['services.stripe.secret' => 'stripe-test-secret']);
        $existingPurchase = $this->pendingOrder('stripe', 'cs_existing_purchase');
        $existingPurchase->update(['status' => 'paid']);
        $duplicateOrder = $this->pendingOrder('stripe', 'cs_duplicate_purchase');

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_duplicate_purchase' => Http::response([
                'id' => 'cs_duplicate_purchase',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $duplicateOrder->id,
                'metadata' => ['book_order_id' => (string) $duplicateOrder->id],
                'amount_total' => 1250,
                'currency' => 'usd',
            ]),
        ]);

        $this->get(route('payment.stripe.callback', ['session_id' => 'cs_duplicate_purchase']))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('error', 'Payment was confirmed, but you already have an active purchase for this book. Contact support; do not pay again.');

        $this->assertDatabaseHas('book_orders', [
            'id' => $existingPurchase->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('book_orders', [
            'id' => $duplicateOrder->id,
            'status' => 'review',
        ]);
    }

    public function test_repeated_checkout_reuses_the_existing_order_and_payment_url(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.test/resume'],
            ]),
        ]);
        $checkout = [
            'book_id' => $this->book->id,
            'quantity' => 1,
            'purchase_country' => 'Nigeria',
            'payment_provider' => 'paystack',
        ];

        $this->actingAs($this->customer())
            ->post(route('pay'), $checkout)
            ->assertRedirect('https://checkout.paystack.test/resume');

        $order = BookOrder::firstOrFail();
        $reference = $order->paystack_reference;

        $this->get(route('books.checkout', $this->book))
            ->assertOk()
            ->assertSee('A pending order already exists for this book.')
            ->assertSee('NGN 5,000.00')
            ->assertSee('No second order will be created.');

        $this->post(route('pay'), array_merge($checkout, ['quantity' => 4]))
            ->assertRedirect('https://checkout.paystack.test/resume');

        Http::assertSentCount(1);
        $this->assertDatabaseCount('book_orders', 1);
        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'quantity' => 1,
            'amount' => 5000,
            'paystack_reference' => $reference,
            'checkout_url' => 'https://checkout.paystack.test/resume',
            'status' => 'pending',
        ]);
    }

    public function test_failed_payment_initialization_keeps_the_order_for_retry(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::sequence()
                ->push(['status' => false], 500)
                ->push([
                    'status' => true,
                    'data' => ['authorization_url' => 'https://checkout.paystack.test/retry'],
                ]),
        ]);
        $checkout = [
            'book_id' => $this->book->id,
            'quantity' => 1,
            'purchase_country' => 'Nigeria',
            'payment_provider' => 'paystack',
        ];

        $this->actingAs($this->customer())
            ->from(route('books.checkout', $this->book))
            ->post(route('pay'), $checkout)
            ->assertRedirect(route('books.checkout', $this->book))
            ->assertSessionHas('error');

        $order = BookOrder::firstOrFail();
        $this->assertSame('pending', $order->status);

        $this->post(route('pay'), $checkout)
            ->assertRedirect('https://checkout.paystack.test/retry');

        $this->assertDatabaseCount('book_orders', 1);
        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'pending',
            'paystack_reference' => $order->paystack_reference,
            'checkout_url' => 'https://checkout.paystack.test/retry',
        ]);
        Http::assertSentCount(2);
    }

    public function test_multiple_existing_pending_orders_are_held_for_review(): void
    {
        $firstOrder = $this->pendingOrder('paystack', 'book_ref_duplicate_one');
        $secondOrder = $this->pendingOrder('paystack', 'book_ref_duplicate_two');
        $firstOrder->update(['checkout_url' => 'https://checkout.paystack.test/old-one']);
        $secondOrder->update(['checkout_url' => 'https://checkout.paystack.test/old-two']);

        $this->actingAs($this->customer())
            ->post(route('pay'), [
                'book_id' => $this->book->id,
                'quantity' => 1,
                'purchase_country' => 'Nigeria',
                'payment_provider' => 'paystack',
            ])
            ->assertRedirect(route('books.show', $this->book))
            ->assertSessionHas('error', 'Your previous payment needs support review. No new payment was started.');

        $this->assertDatabaseCount('book_orders', 2);
        $this->assertDatabaseHas('book_orders', [
            'id' => $firstOrder->id,
            'status' => 'review',
            'checkout_url' => null,
        ]);
        $this->assertDatabaseHas('book_orders', [
            'id' => $secondOrder->id,
            'status' => 'review',
            'checkout_url' => null,
        ]);
        Http::assertSentCount(0);
    }

    public function test_nigerian_orders_continue_to_use_paystack(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        Mail::fake();
        $this->book->update(['bk_amount' => 6000]);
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
                    'amount' => 619290,
                    'requested_amount' => 600000,
                    'currency' => 'NGN',
                ],
            ]),
        ]);

        $this->get(route('payment.callback', ['trxref' => $order->paystack_reference]))
            ->assertOk()
            ->assertSee('International Book')
            ->assertSee('Download Book')
            ->assertSee('Read Online');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);
        Mail::assertSent(SendBook::class);
    }

    public function test_verified_legacy_success_order_can_download_the_book(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/books/international-book.pdf', "%PDF-1.4\nPaid book contents");
        $this->book->update(['private_file' => 'private/books/international-book.pdf']);

        $order = $this->pendingOrder('paystack', 'book_ref_download');
        $order->update([
            'status' => 'success',
            'paystack_reference' => 'book_ref_download',
        ]);

        $this->actingAs($this->customer())
            ->get(route('books.download', $this->book))
            ->assertOk()
            ->assertDownload('international-book.pdf');

        $this->assertDatabaseHas('book_access_logs', [
            'book_order_id' => $order->id,
            'event' => 'file_downloaded',
        ]);
    }

    public function test_purchaser_can_reopen_and_read_the_unrestricted_book_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/books/international-book.pdf', "%PDF-1.4\nReader content");
        $this->book->update(['private_file' => 'private/books/international-book.pdf']);

        $order = $this->pendingOrder('paystack', 'book_ref_reader');
        $order->update([
            'status' => 'success',
            'paystack_reference' => 'book_ref_reader',
        ]);
        $customer = $this->customer();
        $this->actingAs($customer);

        $readerUrl = route('books.reader', $this->book);
        $this->get($readerUrl)
            ->assertOk()
            ->assertSee(route('books.file', $this->book), false)
            ->assertDontSee('watermark')
            ->assertDontSee('protected-reader');

        $this->get($readerUrl)
            ->assertOk();

        $this->get(route('books.file', $this->book))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="international-book.pdf"')
            ->assertStreamedContent("%PDF-1.4\nReader content");
    }

    public function test_paystack_requery_marks_verified_success_as_paid(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        $order = $this->pendingOrder('paystack', 'book_ref_requery');
        $order->update(['paystack_reference' => 'book_ref_requery']);

        Http::fake([
            'https://api.paystack.co/transaction/verify/book_ref_requery' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'book_ref_requery',
                    'amount' => 1250,
                    'currency' => 'USD',
                ],
            ]),
        ]);

        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        $this->actingAs($admin)
            ->from(route('admin.book_orders.index'))
            ->get(route('admin.book_orders.requery', $order))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_requery.message', "Payment verified. The book is now available in the customer's library.");

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);

        Http::assertSentCount(1);
        $this->get(route('admin.book_orders.index'))
            ->assertOk()
            ->assertSee("Payment verified. The book is now available in the customer's library.")
            ->assertSee('Verified')
            ->assertDontSee(route('admin.book_orders.requery', $order), false);

        $this->get(route('admin.book_orders.requery', $order))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_requery.message', 'This payment is already verified. Requery is no longer needed.');
        Http::assertSentCount(1);
    }

    public function test_admin_requery_displays_paystack_api_errors_and_keeps_order_pending(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        $order = $this->pendingOrder('paystack', 'book_ref_api_error');
        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        Http::fake([
            'https://api.paystack.co/transaction/verify/book_ref_api_error' => Http::response([
                'status' => false,
                'message' => 'Unauthorized',
            ], 401),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.book_orders.index'))
            ->get(route('admin.book_orders.requery', $order))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_requery.message', 'Paystack could not verify this order (HTTP 401). The order remains pending; contact support and do not retry payment.');

        $this->get(route('admin.book_orders.index'))
            ->assertOk()
            ->assertSee('Paystack could not verify this order (HTTP 401). The order remains pending; contact support and do not retry payment.');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'pending',
        ]);
    }

    public function test_admin_requery_does_not_unlock_an_order_when_success_details_do_not_match(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        $order = $this->pendingOrder('paystack', 'book_ref_wrong_amount');
        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        Http::fake([
            'https://api.paystack.co/transaction/verify/book_ref_wrong_amount' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'book_ref_wrong_amount',
                    'amount' => 619290,
                    'requested_amount' => 1,
                    'currency' => 'USD',
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.book_orders.index'))
            ->get(route('admin.book_orders.requery', $order))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_requery.message', 'Paystack reports success, but the following order details do not match: amount. The order is on hold for manual review; no new payment should be started.');

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'review',
        ]);

        $this->actingAs($this->customer())
            ->post(route('pay'), [
                'book_id' => $this->book->id,
                'quantity' => 1,
                'purchase_country' => 'Nigeria',
                'payment_provider' => 'paystack',
            ])
            ->assertRedirect(route('books.show', $this->book))
            ->assertSessionHas('error', 'Your previous payment needs support review. No new payment was started.');

        $this->assertDatabaseCount('book_orders', 1);
        Http::assertSentCount(1);
    }

    public function test_admin_requery_uses_paystack_requested_amount_when_fees_raise_the_charged_amount(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        $order = $this->pendingOrder('paystack', 'book_ref_with_fees');
        $order->update([
            'amount' => 6000,
            'status' => 'review',
            'transaction_currency' => 'NGN',
        ]);
        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        Http::fake([
            'https://api.paystack.co/transaction/verify/book_ref_with_fees' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'book_ref_with_fees',
                    'amount' => 619290,
                    'requested_amount' => 600000,
                    'currency' => 'NGN',
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.book_orders.index'))
            ->get(route('admin.book_orders.requery', $order))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_requery.message', "Payment verified. The book is now available in the customer's library.");

        $this->assertDatabaseHas('book_orders', [
            'id' => $order->id,
            'status' => 'paid',
            'amount' => 6000,
            'transaction_currency' => 'NGN',
        ]);
    }

    public function test_admin_requery_does_not_mark_a_second_successful_order_paid(): void
    {
        config(['services.paystack.secret_key' => 'paystack-test-secret']);
        $existingPurchase = $this->pendingOrder('paystack', 'book_ref_existing_paid');
        $existingPurchase->update(['status' => 'paid']);
        $duplicateOrder = $this->pendingOrder('paystack', 'book_ref_duplicate_paid');
        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        Http::fake([
            'https://api.paystack.co/transaction/verify/book_ref_duplicate_paid' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'reference' => 'book_ref_duplicate_paid',
                    'amount' => 1250,
                    'currency' => 'USD',
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.book_orders.index'))
            ->get(route('admin.book_orders.requery', $duplicateOrder))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_requery.message', 'Paystack confirms payment, but another active paid order already exists for this book. This order needs support review; do not pay again.');

        $this->assertDatabaseHas('book_orders', [
            'id' => $existingPurchase->id,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('book_orders', [
            'id' => $duplicateOrder->id,
            'status' => 'review',
        ]);
    }

    public function test_admin_can_delete_a_pending_book_order(): void
    {
        $order = $this->pendingOrder('paystack', 'book_ref_delete_pending');
        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        $this->actingAs($admin)
            ->get(route('admin.book_orders.index'))
            ->assertOk()
            ->assertSee(route('admin.book_orders.destroy', $order), false)
            ->assertSee('Delete this unpaid order? This cannot be undone.');

        $this->actingAs($admin)
            ->delete(route('admin.book_orders.destroy', $order))
            ->assertRedirect(route('admin.book_orders.index'))
            ->assertSessionHas('book_order_action.message', 'Book order deleted.');

        $this->assertDatabaseMissing('book_orders', ['id' => $order->id]);
    }

    public function test_admin_cannot_delete_paid_or_legacy_success_book_orders(): void
    {
        $admin = new User([
            'first_name' => 'Book',
            'last_name' => 'Admin',
            'email' => 'book-admin@example.com',
            'is_admin' => true,
        ]);
        $admin->id = 1;
        $admin->exists = true;

        foreach (['paid', 'success'] as $status) {
            $order = $this->pendingOrder('paystack', 'book_ref_delete_'.$status);
            $order->update(['status' => $status]);

            $this->actingAs($admin)
                ->get(route('admin.book_orders.index'))
                ->assertOk()
                ->assertDontSee(route('admin.book_orders.destroy', $order), false);

            $this->delete(route('admin.book_orders.destroy', $order))
                ->assertRedirect(route('admin.book_orders.index'))
                ->assertSessionHas('book_order_action.message', 'Only pending, failed, or abandoned orders can be deleted. Paid purchase records are retained.');

            $this->assertDatabaseHas('book_orders', [
                'id' => $order->id,
                'status' => $status,
            ]);
        }
    }

    public function test_customer_without_a_paid_order_cannot_download_a_book(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/books/international-book.pdf', "%PDF-1.4\nPaid book contents");
        $this->book->update(['private_file' => 'private/books/international-book.pdf']);
        $this->pendingOrder('paystack', 'book_ref_pending');

        $this->actingAs($this->customer())
            ->get(route('books.download', $this->book))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('book_access_logs', 0);
    }

    public function test_customer_without_a_paid_order_cannot_read_the_book_file(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('private/books/international-book.pdf', "%PDF-1.4\nReader content");
        $this->book->update(['private_file' => 'private/books/international-book.pdf']);
        $this->pendingOrder('paystack', 'book_ref_unpaid');

        $this->actingAs($this->customer())
            ->get(route('books.file', $this->book))
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('error');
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
            'paystack_reference' => $provider === 'paystack' ? $providerReference : null,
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
