---
paths:
  - 'app/Models/Athlete*.php,app/Actions/Athletes/**,resources/views/pages/athletes/**,resources/views/components/⚡athlete-visit-notes.blade.php,config/athletes.php,routes/athletes.php'
---

# Components

## Athletes module: per-session payment, separate from Patient
Athletes are deliberately not Patients and never appear in clinical notes or agency invoices. They pay per session: `athlete_visits.amount` snapshots the rate at check-in, and "owes" always means `AthleteVisit::unpaid()` (unpaid and amount > 0). Always check in through `Athlete::checkIn()`, which prevents double charges. Timestamps are UTC, but "today" and displayed times use `config('athletes.timezone')`; never use `today()` here. Payment texts need recorded consent, go to a minor's guardian, and carry no health details. Gated by `athletes.manage`, granted to live roles by migration because re-running the seeder resets roles.
