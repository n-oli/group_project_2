# Music Player

## Bonus features

- **Search**: search songs by title, artist, album or genre on the Browse page,
  with live suggestions while you type and your recent searches. Favorites,
  playlists and the admin pages have their own search box too.
- **Dark / light mode**: the moon/sun button in the navbar switches the theme.
  The choice is remembered for the next visit (`assets/theme.js`).
- **Accessibility**: icon buttons have screen-reader labels (`aria-label`),
  success and error messages are announced, form fields have labels, and
  everything works with the keyboard.
- **Rollback**: actions that change several tables at once (sign-up, removing a
  song, password reset, deleting an account, first Google sign-in) run in a
  transaction. If one step fails, `$pdo->rollBack()` undoes all of them.
- **Documented README**: this file covers setup, features, tests and the file map.

## Run locally with XAMPP

Start Apache and MySQL/MariaDB in XAMPP. Put this repository in `htdocs/decibel`
(Linux: `/opt/lampp/htdocs/decibel`; Windows: `C:\xampp\htdocs\decibel`).
Import `sql/schema.sql` into MariaDB using phpMyAdmin, then open
`http://localhost/decibel/`. **The schema import drops and recreates `music_player`;
use it for initial setup only, or back up existing data first.**

The default connection in `includes/db.php` uses `127.0.0.1:3306`, database
`music_player`, username `root`, and an empty password. Local installations can
override these using `MUSIC_DB_HOST`, `MUSIC_DB_PORT`, `MUSIC_DB_NAME`,
`MUSIC_DB_USER`, and `MUSIC_DB_PASSWORD` environment variables. Restart Apache
after changing its environment. PHP needs the `pdo_mysql` extension.

### Accounts and dashboards

- Register an account at `register.php`; public registration always creates a listener.
- Listeners go to `listener/index.php`; administrators go to `admin/index.php`.
- `profile.php` shows only the signed-in account's information, including optional
  contact details. The admin dashboard also lists registered users.
- Dashboard permissions are checked against the database on every request.
  Logout uses a POST form with a CSRF token, as do login and registration.
- `welcome.php` remains the common entry point and redirects to the appropriate dashboard.

To create your first administrator, register normally, then run this SQL in
phpMyAdmin's `music_player` database, replacing `your_username`:

```sql
UPDATE users u
JOIN credentials c ON c.user_id = u.user_id
JOIN roles r ON r.role_type = 'admin'
SET u.role_id = r.role_id
WHERE c.username = 'your_username';
```

Refresh the app or log in again to reach the admin dashboard. There are no
preconfigured passwords or public admin registration. The application uses the
existing `listener` and `admin` roles; guest accounts are not part of this schema.

The dashboard layout, account information, and admin directory are adapted from
Joshua Connor's CSC235 classroom login example. The application keeps Kofi's PDO
queries, password hashing, registration transaction, and music-player schema.
`csc235_login/` remains a separate reference and is not required to run the app.
Password recovery: `forgot_password.php` emails a one-time link that works for
30 minutes. XAMPP has no mail server by default, so the email is only delivered
once PHP is set up to send mail.

### Managing the catalog (admin)

Admins have full create, read, update and delete for artists, albums and songs.
Open the admin dashboard and click **Manage catalog (edit / delete)**, or go to
`admin/manage.php`. It lists everything in three tabs (Songs, Albums, Artists).

- **Add**: the green "Add" buttons open `admin/add_song.php`, `add_album.php`
  and `add_artist.php`, as before.
- **Edit**: each row's Edit button opens the same add form with `?id=` (for
  example `admin/add_album.php?id=5`), already filled in. Saving updates the row.
  For albums and artists, choosing a new cover or photo replaces the old one and
  deletes the old file from `uploads/`; leaving the file field empty keeps it.
  Editing a song changes its details and keeps its audio file.
- **Delete albums and artists**: the Delete button asks for confirmation, then
  posts to `admin/delete.php` (POST with a CSRF token only). To avoid losing data
  by accident, an album that still has songs, or an artist who still has albums
  or songs, cannot be deleted; the page explains what to remove first.
- **Remove songs**: the Remove button opens `admin/remove_song.php`, which asks
  for confirmation, removes the song from every playlist and favorites list, and
  deletes its uploaded audio file. `admin/songs.php` searches the whole catalog.
- An album that already has songs cannot be moved to a different artist.
- After saving or deleting, `manage.php` shows a one-time message at the top.

### Optional Google sign-in

Google sign-in is hidden until it is configured. To enable it, copy
`includes/oauth_config.example.php` to `includes/oauth_config.php` and replace
the example client ID and secret with credentials from your Google OAuth client.
Set `redirect_uri` to the exact public URL of `oauth/google_callback.php` for
your installation (for the documented XAMPP path, that is
`http://localhost/decibel/oauth/google_callback.php`). Register that same URL
as an authorized redirect URI in the Google OAuth client. The private config
file is ignored by Git; do not commit its secret. Local username/password login
works without Google configuration.

### Authentication checks

With PHP CLI and MariaDB running, run `php tests/auth_flow.php` from the repository.
It creates and removes a uniquely named test database and starts temporary PHP
servers on loopback. It never imports the schema into your `music_player` database.
The test database user must have permission to create and drop a database.


### Where things are (start here if you are new)

Every PHP file begins with a comment block explaining what it does and how
to use it. A good reading order is `includes/app.php` -> `includes/auth.php`
-> `login.php` -> `admin/add_artist.php`.

```
index.php, welcome.php     Entry points; forward you to the right dashboard
login.php, register.php    Log-in and sign-up forms
logout.php                 Ends the session (POST only)
profile.php                "My account" page
listener/index.php         Listener home page
listener/browse.php        Browse page to see the available music and play
admin/index.php            Admin dashboard: counts, latest songs, all users
admin/add_*.php            Admin forms to add an artist, album, or song; with ?id= they edit one
admin/manage.php           Catalog manager: lists songs, albums, artists with Edit / Delete
admin/delete.php           Deletes an album or artist (POST only, from manage.php)
admin/songs.php            Search all songs, with Edit and Remove links
admin/remove_song.php      Confirms and removes one song and its audio file
includes/app.php           Helpers: app_url(), escape(), redirect_to(), CSRF
includes/auth.php          current_user() and require_user('role')
includes/db.php            Database connection ($pdo)
includes/player.php        Playback engine for the music at the bottom of the browse page
includes/header.php        Top of every page (Bootstrap + navbar)
includes/footer.php        Bottom of every page
includes/errors.php        Red box listing a form's $errors
includes/upload.php        save_image(), save_audio() for uploads; delete_upload() removes old files
includes/song_search.php   Search used by Browse, favorites, playlists and admin pages
song_suggestions.php       Live search suggestions (returns JSON)
assets/style.css           Small custom styles on top of Bootstrap
assets/player.js           JavaScript to control the browser playback engine and handle the event from the player.php
assets/song_search.js      Shows live suggestions under the search box
assets/theme.js            Dark/light mode button
sql/schema.sql             Creates the database
tests/auth_flow.php        Automatic test of login, playlists, uploads and admin edit/delete
```

The pattern every new page should follow:

```php
<?php
require __DIR__ . '/includes/auth.php';
$user = require_user();              // or require_user('admin')
$pageTitle = 'My page';
require __DIR__ . '/includes/header.php';
?>
<h1>Hello, <?= escape($user['first_name']) ?></h1>
<?php require __DIR__ . '/includes/footer.php'; ?>
```


# Project Timeline: Decibel Music Player

---

| Date Window | Phase / Milestone | Deliverables & Scope |
| :--- | :--- | :--- |
| **Oct 12 – Oct 14** | **Project Proposal** | Finalize project scope, team roles, requirements specification, and architecture pitch. |
| **Oct 15 – Oct 28** | **Database & Auth Setup** | Initialize Git repository, design relational schema (Users, Songs, Playlists, Favorites), and implement authentication flows (login, register, reset password). |
| **Oct 29 – Nov 15** | **Core Player & Features Implementation** | Implement audio playback engine (play, pause, skip, seek, volume control), user library storage, and catalog search. |
| **Nov 15 – Nov 25** | **Admin Dashboard & UI Polishing** | Build administrative CRUD tools for catalog management (metadata and audio tracks) and refine frontend responsiveness and styling. |
| **Nov 25 – Nov 30** | **Testing & Final Polishing** | Comprehensive integration testing, bug fixes, edge-case handling, and final UI adjustments. |
| **Dec 02** | **Going Live & Final Presentation** | Final production deployment, live software demonstration, and system architecture presentation. |

---


## [Google Slides Link](https://docs.google.com/presentation/d/178jxpI_u8MC1a92iQgB96laRj2GbqkLb/edit?usp=sharing&ouid=112873102160782668801&rtpof=true&sd=true)

----
## [Lucid chart ER diagram link](https://lucid.app/lucidchart/abe4a5e8-3658-485a-b0ff-90a735792a0e/edit?viewport_loc=-360%2C-631%2C5172%2C3075%2Cpage1&invitationId=inv_c80a8146-5823-4068-9b54-8bb586825b81)
