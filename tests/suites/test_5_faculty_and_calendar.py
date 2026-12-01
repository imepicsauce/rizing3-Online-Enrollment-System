"""Registrar, faculty and student paths through subject assignments and enrollment windows."""
from datetime import datetime, timedelta, timezone
from helpers import al, check, client, finish, login, sql, token

# On an older installation a returning user may sign in before anyone registers.
sql("DROP TABLE faculty_subject, enrollment_window")
sql("ALTER TABLE usertbl DROP COLUMN must_change_password")
admin = client()
check("registrar can sign in directly after a schema upgrade",
      login(admin, "admins", "admins")[2] == "Admin/adminindex.php")
student = client()
check("returning student can sign in with the existing student ID and password",
      login(student, "2014-052", "123456")[2] == "student/studentindex.php")

faculty_page = "Admin/faculty.php"
csrf = token(admin(faculty_page)[1])
for login_name in ["faculty_one", "faculty_two"]:
    _, html, _ = admin(faculty_page, {"token": csrf, "name": login_name, "login": login_name,
                                    "password": "faculty-password", "create": "1"})
    check("registrar creates " + login_name, "Faculty account created" in al(html))

faculty = client()
_, html, destination = login(faculty, "faculty_one", "faculty-password")
check("faculty land on an empty teaching schedule", destination == "faculty/index.php" and "has not assigned" in html)
for page in [faculty_page, "Admin/calendar.php", "Admin/approvals.php", "Admin/userreg.php", "student/enroll.php"]:
    check("faculty cannot access " + page, faculty(page)[0] == 302)
check("student cannot access faculty schedule", student("faculty/index.php")[0] == 302)

subject = sql("SELECT ID FROM subjecttbl WHERE subjectcode='IT201'")
for name in ["faculty_one", "faculty_two"]:
    account = sql(f"SELECT ID FROM usertbl WHERE username='{name}'")
    _, html, _ = admin(faculty_page, {"token": csrf, "subject": subject, "faculty": account})
    check("assignment saved for " + name, "Assignment updated" in al(html))
    html = faculty("faculty/index.php")[1]
    check("faculty schedule reflects current assignment to " + name, ("IT201" in html) == (name == "faculty_one"))
    check("other subjects stay private", "IT202" not in html)

# Faculty dashboard, weekly schedule and class lists.
original = sql("SELECT CONCAT_WS('|', semester, day, time, room) FROM subjecttbl WHERE ID=" + subject).split("|")
sql("UPDATE subjecttbl SET semester='', day='MW', time='08:00-11:00', room='R-201' WHERE ID=" + subject)
sql("UPDATE subjecttbl SET semester='', day='Monday', time='10:00-12:00', room='' WHERE subjectcode='IT202'")
other = sql("SELECT ID FROM subjecttbl WHERE subjectcode='IT202'")
faculty_one = sql("SELECT ID FROM usertbl WHERE username='faculty_one'")
for assigned in [subject, other]:
    admin(faculty_page, {"token": csrf, "subject": assigned, "faculty": faculty_one})
sql("DELETE FROM student_subject")
sql("INSERT INTO student_subject (studentID, subjects, totalunits, approved, semester, school_year) "
    "SELECT '2014-052', 'IT201,IT202', 4, 1, '1st Sem', '2026 - 2027'")
html = faculty("faculty/index.php")[1]
check("faculty dashboard lists subjects with student counts and class list links",
      "IT201" in html and "1 approved" in html and f"classlist.php?subject={subject}" in html)
check("dashboard flags a missing room and an overlapping class",
      "IT202 has no room yet" in html and "IT201 and IT202 overlap on Monday" in html)
html = faculty("faculty/schedule.php?sem=1st%20Sem")[1]
check("weekly schedule places classes on the grid and marks the conflict",
      html.count('class="tt-class') == 3 and "tt-class conflict" in html and "Schedule conflict" in html)
html = faculty(f"faculty/classlist.php?subject={subject}")[1]
check("class list shows the enrolled student", "2014-052" in html and "Flores, Karl Macniel" in html and "Approved" in html)
status, csv, headers = faculty(f"faculty/classlist.php?subject={subject}&format=csv")
check("class list downloads as CSV", status == 200 and "text/csv" in (headers.get("Content-Type") or "")
      and "Student number" in csv and "2014-052,Flores" in csv)
sql("UPDATE studenttbl SET lname='=HYPERLINK(1)' WHERE studnum='2014-052'")
check("CSV cells that look like formulas are neutralised",
      "'=HYPERLINK(1)" in faculty(f"faculty/classlist.php?subject={subject}&format=csv")[1])
sql("UPDATE studenttbl SET lname='Flores' WHERE studnum='2014-052'")
other_faculty = client()
login(other_faculty, "faculty_two", "faculty-password")
status, _, where = other_faculty(f"faculty/classlist.php?subject={subject}")
check("faculty cannot open another instructor's class list", status == 303 and where == "classlist.php"
      and "2014-052" not in other_faculty(f"faculty/classlist.php?subject={subject}&format=csv")[1])
check("student cannot open faculty class lists", student(f"faculty/classlist.php?subject={subject}")[0] == 302)
sql("UPDATE subjecttbl SET semester='{}', day='{}', time='{}', room='{}' WHERE ID={}".format(*original, subject))
sql("UPDATE subjecttbl SET semester='Archived', day='', time='', room='' WHERE subjectcode='IT202'")
sql("DELETE FROM faculty_subject WHERE subjectID=" + other)
admin(faculty_page, {"token": csrf, "subject": subject, "faculty": "0"})
check("registrar can remove an assignment", sql("SELECT COUNT(*) FROM faculty_subject") == "0")

# Teaching assignments: filters and one save for many rows.
html = admin(faculty_page + "?program=bsit&semester=1st+Sem")[1]
check("assignment filters narrow the list to one program and semester",
      "RU-BSIT-101" in html and "RU-BSCS-101" not in html and "RU-BSIT-201" not in html and "RU-BSIT-106" not in html)
ids = [sql(f"SELECT ID FROM subjecttbl WHERE subjectcode='{code}'") for code in ("RU-BSIT-101", "RU-BSIT-102")]
bulk = {"token": csrf, "back": "?program=bsit&semester=1st+Sem", "save": "1", **{f"assign[{i}]": faculty_one for i in ids}}
_, html, where = admin(faculty_page, bulk)
check("saving the table updates every changed row at once", "2 assignments updated" in al(html) and where == "faculty.php?program=bsit&semester=1st+Sem",
      (al(html), where))
check("saving again changes nothing", "No assignment changed" in al(admin(faculty_page, bulk)[1]))
html = admin(faculty_page + "?program=bsit&semester=1st+Sem&teacher=none")[1]
check("unassigned filter hides assigned subjects", "RU-BSIT-101" not in html and "RU-BSIT-103" in html)
admin(faculty_page, dict(bulk, **{f"assign[{i}]": "0" for i in ids}))
check("rows can be unassigned from the table", sql(f"SELECT COUNT(*) FROM faculty_subject WHERE subjectID IN ({','.join(ids)})") == "0")

today = datetime.now(timezone(timedelta(hours=8))).date()
def offset(days):
    return (today + timedelta(days=days)).isoformat()

calendar = "Admin/calendar.php"
calendar_token = token(admin(calendar)[1])
def publish(start, adjustment, end):
    return admin(calendar, {"semester":"1st Sem", "starts":offset(start), "adjustment":offset(adjustment),
                            "ends":offset(end), "token":calendar_token})[1]

sql("DELETE FROM student_subject")
sql("DELETE FROM enrollment_window")
check("unpublished semester shows a waiting state", "Awaiting schedule" in student("student/enroll.php")[1])
request = {"sem":"1st Sem", "subject[]":["IT201"], "token":token(student("student/enroll.php")[1])}
review = "student/showsubs.php"
check("dashboard explains unpublished dates and links to an expanded calendar",
      "hasn’t published enrollment dates" in student("student/studentindex.php")[1]
      and 'calendar=1#calendar' in student("student/studentindex.php")[1])
check("unpublished semester blocks submission", "closed" in al(student(review, dict(request, reg="1"))[1]))
check("invalid date order is rejected", "valid dates" in al(publish(3, 2, 1)))
for start, adjustment, end, phase in [(1, 3, 4, "Upcoming"), (0, 1, 2, "Registration"), (-2, 0, 0, "Adjustment"), (-4, -3, -1, "Closed")]:
    check("registrar publishes " + phase, "published" in al(publish(start, adjustment, end)))
    check("calendar shows " + phase, f"<td>{phase}</td>" in student("student/enroll.php")[1])
    html = student(review, dict(request, register="1"))[1]
    check("review availability during " + phase, ("Fee breakdown" in html) == (phase in ["Registration", "Adjustment"]))
check("submission from an earlier review is refused after closing",
      "closed" in al(student(review, dict(request, reg="1"))[1]) and sql("SELECT COUNT(*) FROM student_subject") == "0")
publish(-2, -1, 0)
student(review, dict(request, reg="1"))
check("closing day accepts submissions", sql("SELECT COUNT(*) FROM student_subject") == "1")
record = sql("SELECT ID FROM student_subject")
home = "student/studentindex.php"
check("pending student gets a direct form link as the main action",
      f'class="btn" href="report.php#form-{record}">View Submitted Form' in student(home)[1])
sql("UPDATE student_subject SET approved=1")
check("approved student sees their approved enrollment",
      f'class="btn" href="report.php#form-{record}">View Approved Enrollment' in student(home)[1])
sql("UPDATE student_subject SET approved=0")
admin(calendar, {"semester":"2nd Sem", "starts":offset(-2), "adjustment":offset(-1), "ends":offset(2), "token":calendar_token})
check("another eligible semester takes priority over an already submitted semester",
      'class="btn" href="enroll.php?sem=2nd%20Sem">Choose Subjects' in student(home)[1])
publish(-5, -3, -1)
report = "student/report.php"
student(report, {"token":token(student(report)[1]), "cancel_form":record})
check("closed period preserves a pending form", sql("SELECT COUNT(*) FROM student_subject") == "1" and "cancel_form" not in student(report)[1])
finish()
