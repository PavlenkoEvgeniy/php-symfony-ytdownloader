# Spec Delta

## ADDED Requirements

### Requirement: Signing in to YouTube from the Admin Panel

The Admin Panel SHALL provide a YouTube page that starts a sign-in using the
configured YouTube account credentials and shows the sign-in progress. When
Google asks to confirm the sign-in on a trusted phone, the page SHALL show the
number to choose on that phone. When Google asks for a verification code, the
page SHALL accept the code from the administrator. A successful sign-in SHALL
save the account cookies for downloads; a failed or abandoned sign-in SHALL
leave existing cookies unchanged.

#### Scenario: Sign-in challenge shows the number to match

- **WHEN** the administrator starts the YouTube sign-in and Google asks to confirm it on the trusted phone
- **THEN** the YouTube page shows the number to choose on the phone
- **AND** the page refreshes to show the sign-in result

#### Scenario: Sign-in succeeds

- **WHEN** the administrator completes the confirmation on the phone
- **THEN** the account cookies are saved for downloads
- **AND** the page reports that the sign-in succeeded

#### Scenario: Verification code can be submitted

- **WHEN** Google asks for a verification code and the administrator submits the code
- **THEN** the code is entered into the pending sign-in
- **AND** the sign-in continues

#### Scenario: Failed sign-in keeps existing cookies

- **WHEN** the sign-in fails, times out or is started again while pending
- **THEN** existing account cookies are unchanged
- **AND** the page reports the failure

#### Scenario: Credentials are not configured

- **WHEN** the YouTube account credentials are not configured
- **THEN** the page reports that the sign-in is unavailable
- **AND** starting a sign-in is rejected

#### Scenario: Sign-in request without a valid CSRF token is rejected

- **WHEN** a request to start the YouTube sign-in carries no valid CSRF token
- **THEN** no sign-in is started
- **AND** the admin flash reports an invalid CSRF token

### Requirement: Downloader uses stored YouTube account cookies

When stored YouTube account cookies exist, the Telegram link probe, the size
estimate and every download SHALL pass those cookies to yt-dlp so YouTube can
identify the application as signed in. When the cookies are absent or invalid,
the existing download error handling SHALL apply unchanged.

#### Scenario: Download uses account cookies

- **WHEN** stored YouTube account cookies exist and a YouTube link is requested
- **THEN** the probe, size estimate and download use the stored cookies
- **AND** YouTube receives the signed-in session

#### Scenario: No cookies stored

- **WHEN** no YouTube account cookies have been saved
- **THEN** the download runs without account cookies
- **AND** download errors are handled as before

#### Scenario: Expired cookies

- **WHEN** the stored cookies are no longer accepted by YouTube
- **THEN** the download fails with the existing error handling
- **AND** the administrator can sign in again from the YouTube page
