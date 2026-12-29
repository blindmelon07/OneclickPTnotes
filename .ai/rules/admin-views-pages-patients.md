---
paths:
  - 'app/Models/User.php,app/Concerns/HasPatientCategoryFields.php,resources/views/pages/admin/⚡users.blade.php,resources/views/pages/patients/**'
---

# Admin Views Pages Patients

## Staff can exist by name only, so users.email may be null
Patient forms add PT Assistants by name via `User::findOrAddPtAssistant()`: a user with the role, no email and a random password, so no login (`hasLogin()` is false). Never assume `$user->email` is set. An admin gives them a login later with "Set up login" on /admin/users, which keeps the same user so their patients and visits stay attached. Don't create a second account for them.
