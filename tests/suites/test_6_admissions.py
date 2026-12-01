"""Applicants apply first; only accepted applicants can create a student account."""
import re
from helpers import al, check, clean_page, client, finish, login, sql, token, warns

sql("DELETE FROM login_attempts")
applicant = client()
status, html, _ = applicant("apply.php")
clean_page("application form loads", status, html)
check("application form has no year level field for applicants", 'name="yrlvlsec"' not in html and "Submit Application" in html)
check("landing page leads with applying, not signing in",
      'href="apply.php">Apply for Enrollment' in client()("index.php")[1] and "Sign in to enroll" not in client()("index.php")[1])

form = {"course": "bsit", "fname": "Ana", "minitial": "B", "lname": "Cruz", "gender": "female", "bdate": "2007-03-09",
        "address": "Roxas City", "cnumber": "09123456789", "email": "ana@example.com", "cstatus": "single", "bplace": "Roxas",
        "fathername": "", "mothername": "", "guardianname": "", "elemschool": "", "yrgradelem": "", "hschool": "",
        "yrgradhs": "", "lastschool": "", "yrlast": "", "address2": "", "register": "1"}
users_before = sql("SELECT COUNT(*) FROM usertbl")
status, html, where = applicant("apply.php", dict(form, token=token(html)))
reference = (re.search(r'class="reference-number">(APP-[A-Z0-9]{8})<', html) or [None, ""])[1]
check("submitting an application shows a reference number", status == 303 and where == "status.php" and reference, al(html))
check("applying creates no account or student record",
      sql("SELECT COUNT(*) FROM usertbl") == users_before and sql("SELECT COUNT(*) FROM studenttbl WHERE lname='Cruz'") == "0")
check("application is stored as pending", sql(f"SELECT status FROM applications WHERE reference='{reference}'") == "pending")

again = client()
html = again("apply.php", dict(form, token=token(again("apply.php")[1])))[1]
check("a second application for the same person is refused", "already under review" in al(html)
      and sql("SELECT COUNT(*) FROM applications WHERE lname='Cruz'") == "1")

def lookup(c, ref, bdate):
    return c("status.php", {"reference": ref, "bdate": bdate, "token": token(c("status.php")[1])})[1]

checker = client()
check("wrong birthdate finds nothing", "couldn’t find" in al(lookup(checker, reference, "2000-01-01")))
html = lookup(checker, reference.lower(), "2007-03-09")
check("status shows the application under review (reference is case-insensitive)", "Under review" in html and "Student ID" not in html)

def claim(c, sid, ref, bdate, pw, pw2=None):
    return c("register.php", {"id": sid, "reference": ref, "bdate": bdate, "password": pw,
                              "password2": pw if pw2 is None else pw2, "token": token(c("register.php")[1])})

claimer = client()
check("an account cannot be created before acceptance",
      "accepted application" in al(claim(claimer, "26-9999", reference, "2007-03-09", "long-enough-pw")[1]))

registrar = client()
login(registrar, "admins", "admins")
page = registrar("Admin/applications.php")[1]
check("registrar sees the pending application", "Cruz, Ana" in page and reference in page and not warns(page))
check("registrar home links pending applications", "1 waiting for review" in registrar("Admin/adminindex.php")[1])
for who, (user, pw) in {"student": ("2014-052", "123456")}.items():
    other = client(); login(other, user, pw)
    check(who + " cannot open the applications page", other("Admin/applications.php")[0] == 302)

app_id = sql(f"SELECT ID FROM applications WHERE reference='{reference}'")
html = registrar("Admin/applications.php", {"application": app_id, "yearlevel": "I-2", "accept": "1", "token": token(page)})[1]
student_id = sql(f"SELECT studnum FROM applications WHERE reference='{reference}'")
check("accepting issues a student ID", re.fullmatch(r"\d{2}-\d{4}", student_id) and student_id in al(html), al(html))
check("accepted student record carries the application details and year level",
      sql(f"SELECT CONCAT_WS('|', fname, lname, course, yearlvl, emailaddress) FROM studenttbl WHERE studnum='{student_id}'") == "Ana|Cruz|bsit|I-2|ana@example.com")
check("the issued account has no password until the student creates it",
      sql(f"SELECT password FROM usertbl WHERE username='{student_id}'") == "")
check("the account cannot be used to sign in yet", login(client(), student_id, "")[2] != "student/studentindex.php"
      and login(client(), student_id, "2007-03-09")[2] != "student/studentindex.php")
html = registrar("Admin/applications.php", {"application": app_id, "yearlevel": "I-2", "accept": "1", "token": token(page)})[1]
check("accepting twice issues no second ID", "already decided" in al(html) and sql("SELECT COUNT(*) FROM studenttbl WHERE lname='Cruz'") == "1")

html = lookup(checker, reference, "2007-03-09")
check("status shows the student ID and the create-account link", student_id in html and f'register.php?id={student_id}' in html)
check("wrong reference is refused", "accepted application" in al(claim(claimer, student_id, "APP-WRONG000", "2007-03-09", "long-enough-pw")[1]))
check("short password is refused", "10 characters" in al(claim(claimer, student_id, reference, "2007-03-09", "short")[1]))
check("mismatched passwords are refused", "do not match" in al(claim(claimer, student_id, reference, "2007-03-09", "long-enough-pw", "other-long-pw")[1]))
status, html, where = claim(claimer, student_id, reference, "2007-03-09", "long-enough-pw")
check("accepted applicant creates the account and lands on sign-in with the ID filled in",
      where == "portal.php" and "account is ready" in al(html) and f'value="{student_id}"' in html)
_, html, where = login(client(), student_id, "long-enough-pw")
check("new student signs in straight to the dashboard", where == "student/studentindex.php", where)
check("the account can only be created once",
      "already been created" in al(claim(client(), student_id, reference, "2007-03-09", "another-long-pw")[1]))
check("status page now points to sign-in", "account is ready" in lookup(client(), reference, "2007-03-09"))

# Declined applications explain why and allow a new application.
other_form = dict(form, fname="Ben", lname="Diaz", bdate="2006-12-01", email="ben@example.com")
c = client()
html = c("apply.php", dict(other_form, token=token(c("apply.php")[1])))[1]
ben_ref = re.search(r'class="reference-number">(APP-[A-Z0-9]{8})<', html)[1]
ben_id = sql(f"SELECT ID FROM applications WHERE reference='{ben_ref}'")
page = registrar("Admin/applications.php")[1]
registrar("Admin/applications.php", {"application": ben_id, "note": "Incomplete school records", "decline": "1", "token": token(page)})
html = lookup(client(), ben_ref, "2006-12-01")
check("declined applicant sees the decision and the registrar's note", "Not accepted" in html and "Incomplete school records" in html)
check("declined applicant cannot create an account",
      "accepted application" in al(claim(client(), "26-0001", ben_ref, "2006-12-01", "long-enough-pw")[1]))
c = client()
html = c("apply.php", dict(other_form, token=token(c("apply.php")[1])))[1]
check("declined applicant may apply again", "reference-number" in html)

c = client()
html = c("apply.php", dict(form, token=token(c("apply.php")[1])))[1]
check("an enrolled student cannot apply again", "already" in al(html))

sql("DELETE FROM login_attempts")
blocked = client()
for _ in range(5):
    lookup(blocked, "APP-NOPE0000", "2000-01-01")
check("repeated failed status lookups are slowed down", "Too many attempts" in al(lookup(blocked, reference, "2007-03-09")))
sql("DELETE FROM login_attempts")
finish()
