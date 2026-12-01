# Rizing University enrollment portal

PHP and MySQL enrollment portal for students, faculty, and the registrar.

## Setup (XAMPP)
1. Copy this folder into `htdocs`.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. Open `http://localhost/<folder-name>/`. No import is needed: on the first page load the portal creates the
   `rizing_enrollment` database and all its tables from `database/rizing_enrollment.sql`.
   An existing database that already has its tables is never changed by this step.
4. Log in with one of the sample accounts in the SQL file.

To reset to the sample data, drop the `rizing_enrollment` database in phpMyAdmin and reload the portal.
Automatic setup needs a database user that may create databases (XAMPP's `root` can). With a restricted user,
import `database/rizing_enrollment.sql` once in phpMyAdmin instead.

Database settings live in one place: `config/connection.php` (override in `config/db.local.php`).

## Upgrading an existing installation

Registration and sign-in check for the password-change column and the faculty and enrollment calendar tables. If any are missing, the application applies `database/migrations/2026-enrollment-access.sql` when its database user has schema permissions. On restricted installations, select the existing enrollment database in phpMyAdmin and import that migration with a database administrator account. The migration can be rerun after a partial upgrade. In the registrar workspace, open **Enrollment schedule** and publish the registration, adjustment, and closing dates for each semester. Existing installations start with unpublished dates. A fresh sample installation includes illustrative dates for 2026–27.

The first registration creates the student ID counter if it is missing and the application database user has permission to create tables. If your installation uses a restricted database user, import `database/migrations/2026-student-id-format.sql` into the existing enrollment database using phpMyAdmin or an account with schema permissions. Existing student IDs remain valid.

Enrollment applications need the `applications` table. The application creates it on first use if its database user may create tables. Otherwise import `database/migrations/2026-admissions.sql`.

If a registration displays a `REG-` reference, check the PHP error log for the matching MySQL number and source line. For `REG-1142`, import both migrations listed above with a database administrator account. For `REG-1054` on an older installation, import the enrollment access migration to add `usertbl.must_change_password`. The full sample schema resets existing records and is for fresh installations only.

## Accounts and enrollment

- **Students** apply first. Applicants fill in the **Apply for enrollment** form and get a reference number such as `APP-K7M2Q9XA`. No account exists yet. The registrar reviews applications under **Applications** and either accepts them, which issues a student ID such as `26-0001`, or marks them as not accepted with an optional note. The first two digits of the ID are the registration year in Manila, and the four-digit sequence starts at 0001 each year. Applicants check **Application status** with their reference number and birthdate. Once accepted, they see their student ID and use **Create your student account** (student ID, reference number, birthdate and a password of at least 10 characters) to set their password. Then they sign in and enroll in subjects. Students the registrar adds directly under **Students** still sign in with their birthdate and change it on first sign-in.
- **Faculty** sign in with accounts issued under **Faculty access**. Their portal has a teaching overview, a weekly schedule grid that flags overlapping classes, and printable class lists with a CSV download. Registrars assign instructors one program at a time and save all changes at once.
- **Registrars** publish the dates in Manila time. Registration and adjustment both allow submissions through the last day inclusive. During these windows students can replace a pending form. Changes to approved forms go through the registrar.
- The sample calendar adapts the phased registration and adjustment approach used by [UC Berkeley](https://registrar.berkeley.edu/registration/enrollment/). Rizing sets its own deadlines.

## Folder structure
```
index.php            university homepage
portal.php           portal sign-in
apply.php            enrollment application (no account yet)
status.php           application status lookup
register.php         create a student account after acceptance
faculty/             faculty teaching schedule
config/db.php        the one database connection
includes/            code shared by Admin and student (auth.php: login/role/CSRF helpers, logout.php)
assets/css/          style.css (the one stylesheet) + vendor/ (DataTables, jQuery UI)
assets/js/           jQuery, DataTables, easing
assets/img/          all images
Admin/               admin pages; Admin/includes/ holds the admin menus
student/             student pages; student/includes/ holds the student menus
database/            rizing_enrollment.sql (InnoDB tables with foreign keys)
```

## Original notes
```
event driven programming:
Rizing University enrollment portal

Missing:
- File Structure
- CSS
- Iba pang pages (pa-double check)
- ALL content

Done:
- Report Generator + Student Curriculum/Report
- All pages working (DOUBLE CHECK)
```

## Notes on passwords and settings

- Passwords are stored hashed. The sample accounts in `database/rizing_enrollment.sql` still have plain-text passwords; each is converted to a hash automatically the first time that user logs in.
- School year, per-unit fee, entrance/internet/misc/lab/tutorial fees and the semester names are in `config/settings.php`.
- Admins approve student enrollment forms from the **Approvals** page. A student can have one form per semester per school year; a pending form can be cancelled by the student, an approved one is locked.
- Admins manage courses from the **Courses** page, and can edit any student (including resetting the password) or subject from the lists.
- Database login: defaults suit XAMPP (`root`, no password). For other settings copy `config/db.local.example.php` to `config/db.local.php` (git-ignored) and edit it.
- Login is limited to 5 wrong passwords per username and address, then blocked for 15 minutes (table `login_attempts`).

## Tests

Automated tests live in `tests/`. Run `python tests/run_tests.py` after every change; see `tests/README.md` for setup (XAMPP) and how to read the results. They use a separate throwaway database, never your real one.

## Philippine program catalog and demo people

Fresh installations include four illustrative first-year programs (BSIT, BSCS, BSBA and BSA) with five subjects per semester. For an existing database, select it in phpMyAdmin and import `database/migrations/2026-program-catalog.sql` before using the updated portal. Re-import this migration if the previous eleven-program catalog is already installed. It retires Nursing, Criminology, Tourism Management, Hospitality Management, Civil Engineering, Elementary Education and Psychology from admissions and new enrollment, and archives the PATHFit subjects. Existing students, enrollment reports, and faculty accounts remain intact. The supplied curricula and class meetings are examples for registrar review.

To populate a demo database, import `database/sample-students-faculty.sql` after the catalog and the enrollment access and student ID migrations. Use an account with routine creation privileges. This optional script creates one fictional student and one faculty account per program and assigns the faculty member to its sample offerings. The result lists the assigned student IDs and birthdate passwords. Faculty usernames follow `demo.prof.bsit` and initial passwords follow `RizingDemo-BSIT!`, substituting each program code. These sample credentials are intended for demo databases only.
