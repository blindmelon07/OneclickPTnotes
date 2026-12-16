---
paths:
  - 'app/Models/PlanOfCareSheet.php,resources/views/pages/plan-of-care-sheets/**,resources/views/pdf/plan-of-care-sheets/**,routes/plan-of-care-sheets.php'
---

# Plan Of Care Sheets

## Plan of Care sheet is driven by PlanOfCareSheet::sections()
Ports the client's one-page "PLAN OF CARE ONLY FOR ONE CLICK PT NOTES" PDF as a deliberately standalone module (not linked to Patient or OutpatientForm). The edit form, validation and PDF are all generated from the templates in `PlanOfCareSheet::sections()`: add or reword items only there. Item keys must be unique across sections and are the stored JSON keys, so never rename one without migrating data. The PDF must stay on one letter page (a test ticks everything to check). DomPDF's Helvetica can't print arrows, so the sheet says "Step up/down".
