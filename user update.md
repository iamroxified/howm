# IMPLEMENT CUSTOMER ACCOUNT MANAGEMENT, MY DOWNLOADS AND SEAMLESS BOOK PURCHASE EXPERIENCE
Extend the existing Laravel-based Habitation of Winners Ministries Bookstore with an improved customer account management and purchasing experience.

The objective is to provide authenticated customers with a convenient account menu, access to their purchased digital books and a simplified purchasing process.

Do not replace the existing authentication, Google Sign-In, regional pricing, payment or digital book protection functionality.

## 1. AUTHENTICATED CUSTOMER NAVIGATION
After successful authentication, do not automatically redirect customers to a separate dashboard.

Instead:

- Keep the customer on the current page where possible.
- If authentication was initiated during checkout, return the customer to the selected book or checkout process.
- If no intended destination exists, redirect to the bookstore homepage.
Add a user/profile icon to the main website navigation for authenticated customers.

When clicked, display a dropdown menu containing:

1. My Profile
2. My Downloads
3. Settings
4. Sign Out
Display the customer's name and registered email address at the top of the dropdown.

The menu should:

- Be accessible throughout the website.
- Work on desktop and mobile.
- Close when a menu item is selected or the customer clicks outside it.
- Follow the existing website design and branding.
For unauthenticated visitors, retain the existing Login/Register options.

## 2. CUSTOMER PROFILE
Create a customer profile page where authenticated users can:

- View their registered name and email.
- View and update permitted personal information.
- View their account registration date.
- Manage relevant account details.
- View linked authentication methods where supported.
Ensure sensitive account information cannot be accessed by other customers.

## 3. MY DOWNLOADS / MY LIBRARY
Create a dedicated My Downloads page.

Display all digital books successfully purchased by the authenticated customer.

For each purchased book, display:

- Book cover.
- Book title.
- Purchase date.
- Order reference.
- Purchase currency and amount where appropriate.
- Available reading or download action.
Only show books belonging to the authenticated customer and associated with successfully paid orders.

If a book is protected by the digital rights management system, open it through the secure online reader instead of exposing the original PDF file.

Include:

- An empty-state message for customers who have not purchased any books.
- A prominent Browse More Books link.
- Pagination or appropriate organisation for customers with many purchases.
Customers should retain access to their purchased books according to the applicable purchase licence.

## 4. SEAMLESS PURCHASE FOR AUTHENTICATED CUSTOMERS
When an authenticated customer selects a book for purchase:

- Automatically retrieve their registered name and email from their account.
- Prepopulate these details in the checkout form.
- Do not ask them to enter the same information again.
- Allow additional required information to be collected where necessary.
- Apply the appropriate regional price and currency.
- Display a clear order summary.
- Allow the customer to proceed directly to payment.
The system must validate customer information on the server side.

Do not allow customers to manipulate prices, currency or order ownership through browser requests.

## 5. AUTHENTICATION REQUIREMENT FOR PURCHASES
Customers must be authenticated before completing a purchase.

For unauthenticated customers:

1. Allow them to browse products.
2. When they click Buy Now or proceed to checkout, check their authentication status.
3. If they are not authenticated, redirect them to the login/registration page.
4. Provide both email/password authentication and Google Sign-In.
5. Preserve the selected product, quantity and other necessary checkout information.
6. After successful authentication, return them to the intended purchase or checkout page.
7. Allow them to complete payment without selecting the product again.
Do not force customers to navigate manually back to the bookstore after signing in.

## 6. GOOGLE SIGN-IN INTEGRATION
Ensure Google Sign-In works with the new purchasing workflow.

A customer who authenticates through Google should:

- Have their Google account linked to their bookstore account.
- Have their name and verified email available for checkout.
- Access their existing purchases if their Google account is securely linked to an existing account.
- Retain their order history and book access.
Prevent duplicate customer accounts and ensure account restrictions remain enforced.

## 7. PURCHASE AND ORDER MANAGEMENT
After successful payment:

- Confirm the transaction through the payment gateway's verified server-side response or webhook.
- Mark the order as paid.
- Grant the customer access to the purchased book.
- Make the book available under My Downloads/My Library.
- Send an appropriate purchase confirmation.
- Record the order reference, payment currency, amount and purchase date.
Do not grant book access merely because a customer reaches a payment success page.

## 8. SIGN OUT
Implement a secure logout action.

When a customer signs out:

- Invalidate the authenticated session.
- Regenerate the session token as appropriate.
- Redirect the customer to the bookstore homepage.
- Ensure protected customer pages require authentication.

## 9. SECURITY AND ACCESS CONTROL

- Customers must only see their own profiles, orders and purchased books.
- Use Laravel authentication middleware and authorization policies.
- Protect against insecure direct object references.
- Validate all purchase entitlements on the server.
- Ensure secure book access remains integrated with the existing regional licensing and digital protection rules.
- Prevent unauthenticated access to customer downloads and purchase records.

## 10. IMPLEMENTATION INSTRUCTIONS
Before modifying the application:

1. Inspect the existing Laravel routes, controllers, models, migrations, authentication system, navigation layout, checkout process and order management.
2. Identify existing functionality that can be reused.
3. Inspect the existing product, user, order and payment relationships.
4. Propose the implementation structure before making changes.
5. Avoid creating duplicate pages, routes, tables or authentication mechanisms.
Preserve the current website's design, branding and responsiveness.

After implementation, provide:

- A list of modified and created files.
- Any database migrations required.
- A summary of the new functionality.
- Testing procedures for guest customers, registered customers and Google-authenticated customers.
- Confirmation that existing purchases, regional pricing and protected book access continue working correctly.