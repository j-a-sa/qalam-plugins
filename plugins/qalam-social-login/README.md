# Qalam Social Login

Adds "Sign in with Google", "Sign in with Microsoft" and "Sign in with Apple" buttons to:

- the member sign-in and sign-up pages of Qalam Memberships (1.0.15 or later);
- the dashboard sign-in page, when "Sign-in buttons on the dashboard sign-in" is on.

It replaces Qalam Google Sign-in and takes over its settings on first activation.
## Setup

- Google: in Google Cloud Console > APIs & Services > Credentials, create an OAuth client ID of type Web application with the redirect URI `https://your-domain/auth/google/callback`.
- Microsoft: in Azure Portal > App registrations, register an app for "Personal Microsoft accounts only" with the Web redirect URI `https://your-domain/auth/microsoft/callback`, and create a client secret.
- Apple: in Apple Developer > Certificates, Identifiers & Profiles, create an App ID with Sign in with Apple, then a Services ID with Sign in with Apple on, your domain and the return URL `https://your-domain/auth/apple/callback`. Create a Key for Sign in with Apple and enter the Services ID, Team ID, Key ID and the contents of the .p8 file. The plugin signs a fresh client secret for every sign-in.

## Rules

- Only verified emails are accepted: Google's and Apple's `email_verified` (Apple's private relay addresses included), and for Microsoft only personal accounts (the consumers tenant), whose addresses Microsoft verifies. Work or school accounts are refused, because their email can be set without verification.
- Members: an existing member signs in; a suspended member is refused. Each provider account is linked to its member. The first time a provider vouches for a member whose email was never confirmed (Qalam Memberships 1.1.0 confirms new sign-ups by email), that member's password is replaced and its sessions end, because someone else may have registered the address before its owner; the member is told to use Forgot password to set a new one. A new member is created only when Memberships sign-up is open and "Create a member account on the first sign-in" is on.
- Admins: no account is ever created. The email must match a user who may use the dashboard. Users with two-step verification on must sign in with password and code. Off on the public demo.
- The flow uses state, nonce and PKCE, is tied to one provider, and expires after 10 minutes.
