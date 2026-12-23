# HOWM BOOKSTORE UPDATE: DIGITAL BOOK PROTECTION AND REGIONAL LICENSING

Extend the existing Laravel bookstore to implement a Digital Book Protection and Regional Licensing System for Habitation of Winners Ministries.

The objective is to protect the ministry's digital publications, discourage unauthorised distribution and ensure that customers purchase books under the correct regional pricing and licensing conditions.

## A. Secure Digital Book Access
1. Store original PDF and digital book files outside the public directory.
2. Do not expose direct public URLs to original book files.
3. Allow access only to authenticated users who have successfully purchased the relevant book.
4. Validate the user's purchase entitlement on every reading request.
5. Use secure, expiring access tokens or signed URLs where appropriate.
6. Allow administrators to revoke access when necessary.

## B. Online Book Reader
1. Implement an embedded PDF reader within the customer's account.
2. Do not provide a conventional download button for protected publications.
3. Hide printing and downloading controls where supported by the reader.
4. Disable ordinary right-click and text-selection interactions where practical, without treating these as security controls.
5. Do not expose the original PDF file through publicly accessible browser links.
6. Ensure the reader works on desktop and mobile devices.

## C. Personalised Dynamic Watermarking
Every protected book should display a personalised watermark containing:
- Customer's full name.
- Registered email address.
- Order or transaction reference.
- Purchase date.
- A notice such as "Licensed to this purchaser. Unauthorised redistribution is prohibited."

The watermark should appear repeatedly across the reading experience, including when users navigate between pages.

Where possible, generate a personalised PDF rendering for each customer so that identifying information remains visible in redistributed copies.

## D. Regional Purchase Licensing
Every successful purchase must record:
- Customer ID.
- Book ID.
- Purchase country.
- Transaction currency.
- Amount paid.
- Purchase date.
- Licence region.
- Order reference.

A Nigerian purchase must be recorded as a Nigerian regional licence. An international purchase must be recorded as an international licence.

Do not assume that purchasing a Nigerian licence grants permission to redistribute or resell the publication internationally.

Provide an administrator-controlled regional licensing policy for each book.

## E. Device and Session Management
- Allow administrators to configure the maximum number of registered devices per customer.
- Limit simultaneous reading sessions.
- Allow customers to view and manage their active sessions.
- Provide administrators with the ability to terminate suspicious sessions.
- Log unusual access patterns, including repeated logins from different countries.

Avoid automatically blocking legitimate customers simply because their IP address changes.

## F. Audit and Security Logs
Record:
- Book access history.
- Login country and IP address.
- Device/browser information.
- Session creation and termination.
- Repeated access attempts.
- Suspicious account-sharing patterns.

Provide an administrative report for investigating suspected unauthorised distribution.

## G. Important Technical Requirements
- Use Laravel authentication, policies, middleware and authorization checks.
- Ensure the original files remain private.
- Use server-side entitlement validation.
- Prevent users from accessing another customer's personalised book.
- Protect against insecure direct object references.
- Ensure file delivery does not bypass authorization through caching or permanent URLs.
- Do not compromise the existing bookstore checkout and payment system.

## H. Important Limitation
Do not claim that browser restrictions can completely prevent screenshots, screen recording or copying.

Implement reasonable deterrents and traceability. If stronger commercial-grade DRM is required, assess integration with an appropriate DRM provider.

## I. Before Implementation
Inspect the existing Laravel application, database, authentication, product model, order system and payment integration.

Propose the database changes, architecture, dependencies and implementation plan before modifying existing files.

Implement this as an extension of the existing bookstore, not as an entirely separate application.

Provide a summary of all modified files, migrations, configurations and testing procedures.

Implement Google Sign-In authentication in the existing Laravel-based Habitation of Winners Ministries Bookstore using Laravel Socialite.

Requirements:

1. Inspect the existing authentication architecture before making changes.
2. Add Google OAuth authentication without removing existing email/password login.
3. Add a "Continue with Google" button to the existing login and registration pages.
4. Automatically register new customers using their verified Google account information.
5. Allow existing customers to securely link their Google account without creating duplicate accounts.
6. Store Google's unique user ID in a nullable, unique `google_id` column.
7. Preserve existing user roles, permissions, account status and customer records.
8. Ensure blocked or inactive accounts cannot bypass restrictions through Google authentication.
9. Regenerate the session after successful login.
10. Redirect customers to their intended destination or bookstore dashboard.
11. Ensure Google authentication works with the existing order history, regional pricing, digital book access and licensing systems.
12. Store OAuth credentials in environment variables; never hardcode secrets.
13. Implement appropriate error handling and secure OAuth state validation.

Before implementation, inspect the existing User model, database migrations, authentication controllers, routes, login views and dashboard redirects.

Do not overwrite existing authentication functionality or introduce duplicate user records.

After implementation, provide a summary of changed files, migrations, Google Cloud configuration requirements and testing steps.