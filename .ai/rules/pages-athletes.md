---
paths:
  - 'app/Models/Athlete.php,app/Concerns/HasAthleteProfileFields.php,resources/views/pages/athletes/**'
---

# Pages Athletes

## Athlete private link is a public page
`athletes.profile-link` has no login. It must never show stored answers (only first name and "on file"), blanks never erase, and only fields in `athleteProfileRules()` are accepted, so never add a staff-only field (rate, status, text consent) there. Only the token's hash is stored; the link is rechecked on every Livewire request. Medical notes and current issues are appended, never replaced, so staff-entered allergies survive. A changed reminder number clears text consent. Existing coaches' contact details are never overwritten.
