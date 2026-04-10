=== NestPilotHq SmartFiles – File Manager ===
Contributors:            nestpilothq
Tags:                    file manager, wp file manager, file browser, upload files, file management
Requires at least:       5.8
Tested up to:            6.7
Requires PHP:            7.4
Stable tag:              1.0.1
License:                 GPL-2.0+
License URI:             https://www.gnu.org/licenses/gpl-2.0.html

NestPilotHq SmartFiles: browse, upload, zip, search & manage WordPress files from your dashboard. No FTP needed. Dark mode, AI, role access.

== Description ==

**SmartFiles** is a powerful, modern file manager for WordPress. Manage all your website files directly from the WordPress admin — no FTP client, no cPanel, no extra tools needed.

Whether you're a developer managing code files, a designer organizing media, or a site owner keeping uploads tidy — SmartFiles gives you a fast, beautiful, and secure way to work with your files.

= ✨ Why SmartFiles? =

Most WordPress file managers are outdated, clunky, and insecure. SmartFiles is built from scratch with a modern React interface, strict WordPress security standards, and a design that feels native to the WordPress admin.

= 🚀 Core Features =

**File Management**
* Browse all your WordPress files in a beautiful grid or list view
* Upload files with drag & drop — supports large files via chunked upload
* Create, rename, copy, move, and delete files and folders
* Download any file securely with a single click
* Preview images and text files without leaving the browser
* Right-click context menu for quick actions

**Smart Search**
* Instant filename search across all your files
* Optional full-text content search inside files
* Filter by file type, extension, and date range
* Results ranked by relevance with highlighted matches

**Archive Support**
* Create ZIP archives from any files or folders
* Extract ZIP archives directly in the browser
* Built-in security scan blocks dangerous files from being extracted

**Role-Based Access Control**
* Grant file access to specific WordPress user roles
* Restrict each role to specific folders
* Control read, write, delete, and upload permissions independently
* Perfect for agencies managing client sites

**Dark Mode & Themes**
* Full light mode, dark mode, and system default theme support
* Zero flicker — theme applies before the interface loads
* Preference saved per user, synced across sessions

**AI File Assistant (Optional)**
* Natural language file commands powered by Claude AI
* "Find all images uploaded this month" or "Create a backup of the uploads folder"
* AI suggests actions — you confirm before anything happens
* Requires an Anthropic API key (your key, your control)

**Storage Analytics**
* Visual disk usage breakdown by file type
* See your largest files and most recent uploads at a glance
* Disk free/used chart with SmartFiles vs other usage
* 5-minute cache for fast repeated loads

**Security First**
* Path traversal protection on every file operation
* Blocked dangerous file extensions (PHP, EXE, BAT, etc.)
* Nonce-verified REST API endpoints
* Rate limiting on write operations
* Full activity audit log
* Works safely on all hosting providers

**Works Everywhere**
* Shared hosting, VPS, managed WordPress (WP Engine, Kinsta, Flywheel)
* No external CDN dependencies at runtime
* No Google Fonts — system font stack only
* Graceful degradation if optional features (ZipArchive, AI) are unavailable

= 🛡️ Security =

SmartFiles was built with security as the top priority. Every file operation is validated server-side:

* All paths are validated against the allowed root — no path traversal possible
* File extensions checked against a strict whitelist
* MIME type verification on every upload
* WordPress capability checks on every REST endpoint
* Nonce verification on every request
* Force-delete requires administrator capability

= 💼 Perfect For =

* **Developers** — edit config files, manage themes and plugins, clean up old files
* **Designers** — organize media, manage image libraries
* **Agencies** — control client access with role-based permissions
* **Site Owners** — keep uploads organized without FTP

= 🔧 Requirements =

* WordPress 5.8 or higher
* PHP 7.4 or higher
* PHP ZipArchive extension (for archive features — optional)
* Anthropic API key (for AI assistant — optional)

= 🌐 Links =

* [GitHub (Free)](https://github.com/nestpilothq/smartfiles)
* [Issues & Support](https://github.com/nestpilothq/smartfiles/issues)
* [Releases](https://github.com/nestpilothq/smartfiles/releases)
* [NestPilotHq](https://github.com/nestpilothq)

== Installation ==

= Automatic Installation (Recommended) =

1. Log in to your WordPress admin dashboard
2. Go to **Plugins → Add New**
3. Search for **SmartFiles File Manager**
4. Click **Install Now** then **Activate**
5. Go to **Tools → SmartFiles** to start managing your files

= Manual Installation =

1. Download the plugin ZIP from WordPress.org
2. Go to **Plugins → Add New → Upload Plugin**
3. Upload the ZIP file and click **Install Now**
4. Activate the plugin
5. Go to **Tools → SmartFiles**

= After Activation =

* The plugin creates a secure audit log table in your database
* Default access is restricted to administrators only
* Go to **Tools → SmartFiles → Settings → Permissions** to grant access to other roles

== Frequently Asked Questions ==

= Is SmartFiles safe to use? =

Yes. SmartFiles is built with WordPress security best practices. All file operations are validated server-side, paths are checked against an allowed root directory, dangerous file extensions are blocked, and every request is nonce-verified. It has been built to work safely on all hosting environments.

= Will it work on my shared hosting? =

Yes. SmartFiles is specifically designed to work on all hosting environments including shared hosting, VPS, managed WordPress (WP Engine, Kinsta, Flywheel, Pressable), and multisite. No special server configuration is required.

= Can I give editors or authors access to specific folders only? =

Yes. Go to **Tools → SmartFiles → Settings → Permissions**. You can grant any WordPress role access to specific folders and control exactly what they can do (read, write, delete, upload).

= Does it replace the WordPress Media Library? =

No — SmartFiles works alongside the Media Library. It gives you raw file system access, which is especially useful for managing files outside of wp-content/uploads, editing theme files, or organizing folders that the Media Library doesn't handle.

= Do I need an API key for the AI assistant? =

The AI assistant is completely optional. The core file manager works fully without it. If you want AI-powered natural language commands, you'll need an Anthropic API key. Your key is stored securely in your WordPress database and never exposed to the browser.

= What happens if ZipArchive is not available? =

If your server doesn't have the PHP ZipArchive extension, the compress and extract features are automatically hidden. All other features work normally. Most modern hosting providers have ZipArchive enabled by default.

= Is my data sent anywhere? =

No data is sent anywhere without your explicit configuration. The only external call SmartFiles makes is to the Anthropic API — and only if you have configured an API key and enabled the AI assistant. Your files never leave your server.

= Can I use it on WordPress Multisite? =

SmartFiles works on Multisite but is currently a per-site plugin (not network-activated). Each site manages its own file access settings independently.

= How do I increase the upload file size limit? =

The upload limit is controlled by your PHP configuration (upload_max_filesize and post_max_size in php.ini). SmartFiles displays your current server limits in the Settings page. Contact your hosting provider to increase these limits.

== Screenshots ==

1. **File Manager** — Beautiful grid view with dark mode support
2. **List View** — Compact list view with sortable columns
3. **Upload** — Drag and drop upload with real-time progress bars
4. **Search** — Powerful search with content search and filters
5. **Settings** — Role-based permissions configuration
6. **Analytics** — Storage usage dashboard with file type breakdown
7. **AI Assistant** — Natural language file management commands
8. **Dark Mode** — Full dark theme with zero flicker

== Changelog ==

= 1.0.0 — 2025-01-01 =
* Initial release
* File browser with grid and list view
* Drag and drop upload with chunked support for large files
* Role-based access control
* Full-text search with content search
* ZIP compress and extract
* Dark mode, light mode, and system theme
* Storage analytics dashboard
* AI file assistant (optional, requires Anthropic API key)
* Activity audit log
* Works on all hosting providers

== Upgrade Notice ==

= 1.0.0 =
Initial release of SmartFiles. Install and activate to get started.
