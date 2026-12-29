---
paths:
  - 'app/Models/StagingForm.php,resources/views/pages/staging-forms/**,resources/views/components/week-picker.blade.php'
---

# Views Components

## Weeks are picked with x-week-picker and stored as text
`pta_start_week` and `pta_schedule.*.week_of` use `<x-week-picker wire:model>` (in-house Alpine; Flux free has no date picker). It saves Sunday-Saturday weeks as plain text, e.g. "January 3-9, 2027", so the PDF prints it as is. Older forms hold hand-typed text, so never validate these fields as dates. Use hyphens, not dashes (DomPDF).
