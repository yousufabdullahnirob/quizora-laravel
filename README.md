# Quizora

Online quizzes and exams for classes. Teachers make quizzes, students take them under a strict exam lock with an exact timer, and teachers read the results. Built with Laravel 13 and PHP 8.4.

- **Students** join a class with a code and take quizzes. The exam is cancelled if they leave the exam screen, and is auto-submitted when the time runs out.
- **Teachers** make classes and quizzes, grade short answers, allow retakes and see results with question analysis. With an AI service connected they can also:
  - make questions from a PowerPoint file or a topic (nothing joins the quiz until they accept it)
  - ask about a quiz's results in their own words, for example "koijon fail korse?"
- **Admins** manage users, classes, quizzes and exam attempts.

## How the code is organised

Quizora is a standard Laravel app. Each of the three roles (admin, teacher and student) has its own folder of
controllers and views, so a page is easy to find from its URL: `/teacher/quizzes/5/results` is handled by
`app/Http/Controllers/Teacher/ResultController.php` and drawn by `resources/views/teacher/quizzes/results.blade.php`.

| Folder | What is in it |
|---|---|
| `routes/web.php` | Every page and form address, grouped by role |
| `routes/console.php` | The scheduled work: reminders and auto-submit every minute, the server health check every 2 seconds |
| `app/Http/Controllers/Admin`, `Teacher`, `Student` | What happens on each page, one folder per role |
| `app/Http/Middleware` | Checks run before a page opens: the right role, a blocked account, and the exam lock |
| `app/Models` | The database tables: users, classes, quizzes, questions, attempts, answers, notifications |
| `app/Services` | The main rules, kept out of the controllers (listed below) |
| `app/Services/Ai` | The AI features, in three parts (listed below) |
| `app/Jobs` | AI work that runs in the background queue |
| `resources/views` | The pages: `admin`, `teacher`, `student`, plus `shared` pages, `partials` and `layouts` |
| `public/css/app.css`, `public/js` | The design, and the browser code for the exam page (`quiz.js`) and the rest (`app.js`) |
| `database/migrations` | How the tables are built; `database/seeders` adds the demo accounts |
| `tests/Feature` | Automatic tests for every main flow |
| `deploy` | Example server settings for nginx and the queue worker |

**The main rules (`app/Services`)**

| File | Job |
|---|---|
| `GradingService.php` | Marks answers, submits and cancels attempts, gives retakes |
| `ServerUptime.php` | Tells a student's lost connection apart from our own server being down, and gives lost time back |
| `Reminders.php` | Runs every minute: reminders, "now live" alerts, auto-submit when time is up, result release |
| `QuizReport.php` | A quiz's results: summary numbers, one row per student, analysis per question |
| `Stats.php`, `Leaderboard.php` | Numbers for dashboards, and class rankings |
| `StudentQuizzes.php` | Which quizzes a student can see, with their own progress |
| `QuestionImporter.php` | Adds many questions at once from pasted text |
| `Notifier.php` | In-app notifications (and emails) |

**The AI features (`app/Services/Ai`)**

| Folder | Job |
|---|---|
| `Clients` | Talks to the AI services: Gemini first, Groq as the backup |
| `Questions` | Makes question suggestions from PowerPoint slides or a topic |
| `Results` | Answers a teacher's questions about a quiz's results, with students shown to the AI only as "Student 1", "Student 2"... |

## Run it on your computer

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # SQLite by default, with demo accounts
```

Then run these three, each in its own terminal:

```bash
php artisan serve               # the website: http://127.0.0.1:8000
php artisan queue:work --tries=1 --timeout=300   # AI work in the background
php artisan schedule:work       # timers, reminders, server health check
```

Demo logins (local only, never seeded in production): `teacher@quizora.app` / `teacher123`, `admin@quizora.app` / `admin123`, students `…@quizora.app` / `student123`.

### Turning on the AI helper

Out of the box `QUIZORA_AI_DRIVER=sample`, so the AI helper only returns placeholder
questions. For real questions, in `.env` set `QUIZORA_AI_DRIVER=gemini` and add your
`QUIZORA_AI_KEY` (optionally `QUIZORA_AI_KEY_2` and `QUIZORA_GROQ_KEY`), then
`php artisan config:clear` and restart the server and the queue worker. See
[Settings](#settings-env) for every key. The helper runs as a queued job, so
`php artisan queue:work` must be running or suggestions never appear.

### Windows local dev: SSL/CA certificate

On Windows, PHP's bundled `curl` often has no CA bundle, so every outbound HTTPS call
(Gemini, Groq) fails with `cURL error 60: unable to get local issuer certificate` and
the AI helper reports "no answer". The keys are fine — PHP just can't verify the
certificate. Fix it once:

1. Download [`cacert.pem`](https://curl.se/ca/cacert.pem).
2. In your `php.ini` set both, with the full path:
   ```ini
   curl.cainfo = "C:\path\to\cacert.pem"
   openssl.cafile = "C:\path\to\cacert.pem"
   ```
3. Restart `php artisan serve` and `php artisan queue:work`.

Linux/macOS and the production servers already trust the system CA store, so this
step is Windows-local only.

Before you commit, run:

```bash
vendor/bin/pint
php artisan test
```

## Settings (`.env`)

| Setting | What it does |
|---|---|
| `QUIZORA_AI_DRIVER` | `sample` (no AI: placeholder questions and plain numbers), `gemini`, or `groq` |
| `QUIZORA_AI_KEY`, `QUIZORA_AI_KEY_2` | Google AI Studio keys. The second one is used when the first runs out of quota, so make it in a different Google Cloud project. |
| `QUIZORA_AI_MODEL` | Empty to use the built-in list of Gemini models, or your own comma-separated list. The next model is tried when one is busy. |
| `QUIZORA_GROQ_KEY` | Optional backup: a Groq key. When Gemini cannot answer, Groq is tried. With `QUIZORA_AI_DRIVER=groq`, Groq is used alone. |
| `QUIZORA_GROQ_MODEL` | Empty to use the built-in Groq models, or your own comma-separated list. |

Keys go only in `.env`, which is never committed. When it uses an AI service, Quizora sends only these to Google (or Groq):

- the topic or the slide text
- for results questions, the scores with students named "Student 1", "Student 2" and so on

Names, roll numbers and emails are never sent.

## Put it on a server

A Linux server needs:

1. **PHP 8.3+** with the `pdo_mysql` (or `pdo_pgsql`), `mbstring`, `zip`, `curl` and `openssl` extensions, plus Composer.
2. **MySQL or PostgreSQL.** SQLite cannot handle a whole class submitting at once.
3. **nginx with php-fpm.** `php artisan serve` handles one request at a time, so students would lose their connection and have their exams cancelled. There is an example in [`deploy/nginx.conf`](deploy/nginx.conf).
4. **An upload limit of 20 MB** for slides: `upload_max_filesize = 20M` and `post_max_size = 25M` in php.ini, and `client_max_body_size 25m` in nginx.
5. **A queue worker that always runs.** Without it, the AI helper and "Ask" keep showing "Writing…". Use [`deploy/quizora-worker.conf`](deploy/quizora-worker.conf) with supervisor.
6. **The scheduler, every minute, from cron:**
   ```
   * * * * * cd /var/www/quizora && php artisan schedule:run >> /dev/null 2>&1
   ```
   Without it, expired exams are not auto-submitted and reminders are not sent.

First time on the server:

```bash
git clone <this repository> /var/www/quizora && cd /var/www/quizora
composer install --no-dev --optimize-autoloader
cp .env.example .env     # then edit it: APP_ENV=production, APP_DEBUG=false, APP_URL, database, AI keys
php artisan key:generate
php artisan migrate --force
php artisan quizora:make-admin you@example.com
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

Each update:

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart          # the worker picks up the new code
```

When CSS or JavaScript changes, raise `VERSION` in `public/sw.js` so phones load the new files.
