# LocalPro mobile app

Expo + React Native + TypeScript app stored beside the Laravel website. It follows the supplied showcase with a blue customer marketplace, separate provider workspace, and shared LocalPro account system.

The app opens on sign in. Customer and provider accounts then see different bottom navigation and home screens. The More tab groups messages, notifications, payments, profile, role-specific shortcuts, About LocalPro, support, privacy and terms links. Services, requests, bookings, provider work, earnings, and conversations load from the Laravel database through authenticated APIs. Customers can send and cancel requests, securely pay completed jobs through Paystack, save professionals, edit their profile, and review completed bookings. Providers can accept, decline, quote and schedule jobs, manage their public profile and photo, upload private verification documents, set availability, edit service listings, read customer reviews, and request payouts. In-app updates are stored in Laravel; native push delivery uses Expo Push Service when the app is built with EAS credentials. Tabs refresh their database data whenever they become active.

## Start

```powershell
cd mobile
npm install
npx expo start
```

Press `a` for an Android emulator, `w` for the web preview, or scan the QR code with Expo Go. iOS simulator builds require macOS; a physical iPhone can use Expo Go.

## Structure

```text
src/
  app/                         Expo Router screens and navigation
  features/marketplace/        Service categories and professional cards/data
  features/provider/            Provider dashboard feature code
  services/api/                 Laravel API client
  theme/                        Shared LocalPro colors and spacing
assets/                         App icons, splash screen and images
```

## Authentication

The app's customer and provider registration, login, logout, and password-reset screens use the same Laravel `users` database as the website. Mobile sessions use Laravel Sanctum personal access tokens. Native devices store the token with Expo SecureStore; the web preview stores it in browser local storage.

The Laravel API provides:

```text
POST /api/mobile/auth/register
POST /api/mobile/auth/login
POST /api/mobile/auth/logout       (token required)
GET  /api/mobile/auth/user         (token required)
POST /api/mobile/auth/forgot-password
POST /api/mobile/auth/reset-password
GET  /api/mobile/customer/home
GET  /api/mobile/customer/services
GET  /api/mobile/customer/requests
POST /api/mobile/customer/requests
GET  /api/mobile/customer/bookings
GET  /api/mobile/customer/payments
POST /api/mobile/customer/requests/{id}/pay
POST /api/mobile/customer/payments/verify
GET/PATCH /api/mobile/customer/profile
GET  /api/mobile/customer/favorites
PUT/DELETE /api/mobile/customer/favorites/{providerProfileId}
GET  /api/mobile/customer/reviews
POST /api/mobile/customer/requests/{id}/review
GET  /api/mobile/provider/dashboard
GET/PATCH /api/mobile/provider/profile
PATCH /api/mobile/provider/availability
GET/POST /api/mobile/provider/verifications
POST /api/mobile/provider/profile/photo
GET  /api/mobile/provider/reviews
GET  /api/mobile/provider/requests
PATCH /api/mobile/provider/requests/{id}
GET/POST/PUT/PATCH /api/mobile/provider/services
GET  /api/mobile/provider/earnings
POST /api/mobile/provider/payouts
GET/POST /api/mobile/messages/{requestId}
GET /api/mobile/notifications
PATCH /api/mobile/notifications/{id}/read
POST /api/mobile/notifications/read-all
POST/DELETE /api/mobile/notifications/push-token
```

Provider registration creates a provider profile in the same database. Admin accounts can sign in, but public registration intentionally only offers customer and provider roles.

## Connect the app to Laravel

Copy `.env.example` to `.env`. The app can infer a local Expo Go host in common development setups; set `EXPO_PUBLIC_API_URL` explicitly when needed:

- Android emulator: `http://10.0.2.2:8000`
- iOS simulator: `http://127.0.0.1:8000`
- Physical phone: `http://YOUR_COMPUTER_LAN_IP:8000` (phone and computer must share a network)
- Hosted app: your HTTPS Laravel URL, such as `https://your-app.onrender.com`

For a physical phone, start Laravel with `php artisan serve --host 0.0.0.0`, run Expo in LAN mode (`npx expo start --lan`), and keep the phone and computer on the same Wi-Fi. If Windows Firewall asks, allow PHP on private networks. If auto-detection does not find the computer's LAN address, put that address in `mobile/.env`, for example `EXPO_PUBLIC_API_URL=http://192.168.1.20:8000`.

Run Laravel and apply any pending migrations before using the app:

```powershell
php artisan migrate
php artisan serve --host 0.0.0.0
```

Password reset requires Laravel mail to be configured and working. In development, `MAIL_MAILER=log` writes reset emails into `storage/logs/laravel.log`; a device cannot receive that email. Configure Brevo SMTP (or another mail provider) in Laravel's server environment for real email delivery. The reset email contains an app link (`localpro://reset-password`) and a website fallback.

`EXPO_PUBLIC_API_URL` is public app configuration; never put server API secrets in Expo public variables.

## Payments, notifications, and uploads

Mobile checkout uses the existing server Paystack secret and payment verification service. Configure `PAYSTACK_SECRET_KEY`, `PAYSTACK_PUBLIC_KEY`, and the production `APP_URL` in Laravel. The app never receives the Paystack secret. Successful checkout returns through `/payments/mobile-return` and a `localpro://payment-result` deep link, where the authenticated app asks Laravel to verify the transaction. Apply migrations before using the new mobile endpoints.

Provider photos are limited to 2 MB. Verification accepts JPEG, PNG or PDF files up to 5 MB and stores them privately for admin review. Configure R2/S3 credentials on the Laravel server if provider files should persist across Render deploys; the private local disk is intended for local development.

Google Calendar connection uses the same Google OAuth callback as sign-in and requests the Calendar events scope only when a customer chooses Connect. Apply the pending Laravel migrations before using this connection and add the Calendar events scope to the Google OAuth consent configuration. Booking cards can create or update events and remove them from the connected Google Calendar. Sync sends only the service title, provider name, booking ID, and appointment start/end time; it does not send the service location.

Admin verification images preview in the app. PDF documents are fetched through the authenticated admin API and opened from the app's temporary cache in the native viewer; Android devices need an installed app that can preview PDFs.

Native push notifications require a linked Expo EAS project and valid APNs/FCM credentials. Set `EXPO_PUBLIC_EAS_PROJECT_ID` in the mobile build environment. Then run `eas build:configure`, configure Android/iOS push credentials in EAS, and create a development or preview build. Push permission/token registration is skipped in web previews and Expo Go environments that do not provide a native push token. In-app notifications continue to work without push credentials.

## Builds

```powershell
npx eas-cli login
npx eas-cli build --profile preview --platform android
npx eas-cli build --profile production --platform all
```

The preview profile produces an installable Android APK. Production produces store-ready Android and iOS builds; store signing credentials and store accounts are managed in EAS. See `eas.json` for the profiles.
