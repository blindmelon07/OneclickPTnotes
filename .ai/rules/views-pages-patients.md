---
paths:
  - 'app/Models/Patient.php,app/Models/CoverageOption.php,app/Concerns/HasPatientCategoryFields.php,resources/views/pages/patients/**'
---

# Views Pages Patients

## Patient category fields are shared, and coverage lists are staff-entered
Both patient forms get category, agency, insurance, clinic and coverage from the `HasPatientCategoryFields` trait plus `category-fields.blade.php`; change them there, not per page. Coverage types are fixed in `CoverageOption::typeLabels()`, but the names under them are only ever added by staff via `CoverageOption::findOrAdd()` (never seed them). Print insurance on documents with `Patient::insuranceLabel()`, which keeps a self-pay patient's referral source off clinical paperwork.
