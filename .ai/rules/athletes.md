---
paths:
  - 'app/Models/Coach.php,app/Models/Athlete.php,resources/views/pages/athletes/**'
  - 'app/Models/Athlete.php,app/Models/Coach.php,resources/views/pages/athletes/**,config/livewire.php'
---

# Athletes

## Coaches are names, not users
Coaches live in `coaches` (name only, no login) and are added from athlete registration. Always add through `Coach::findOrAdd()`, which ignores capitalization and extra spaces so a coach is never listed twice. The coach list is staff-entered; never pre-populate it.

## Athlete profile follows the client's RESTLESSBULL spreadsheet
Fields, levels and baseline measures mirror "RESTLESSBULL PERFORMANCE APP.xlsx". `name` is kept in step with `first_name`/`last_name` by the model's saving hook; never set them separately in bulk queries. Up to two coaches via `athlete_coach.slot`; editing a coach's phone/email there changes it for every athlete. BMI, age and countdown are calculated, never stored. Pictures/video sit on the private `local` disk (`Athlete::MEDIA`) and are only served by `athletes.media`. config/livewire.php raises the global upload ceiling to 100MB for the video, so every upload form must set its own `max`.
