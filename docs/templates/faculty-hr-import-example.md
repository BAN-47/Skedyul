# Faculty HR CSV example

Use one row per faculty member. System administrators can upload the CSV through **Bulk Faculty Import** in Skedyul. The importer previews every row before creating accounts.

| Column | Required? | Format |
| --- | --- | --- |
| `employee_id` | Yes | Unique HR employee number. Keep leading zeroes. |
| `first_name` | Yes | Faculty member's given name. |
| `middle_name` | No | Middle name or initial. |
| `last_name` | Yes | Faculty member's family name. |
| `suffix` | No | For example, Jr. or III. |
| `email` | Yes | Work email address. |
| `phone_number` | Yes | Philippine country code `+63` followed by 9 or 10 digits, such as `+639171234567`. Other country codes are rejected with a row-level error. |
| `department_code` | Yes for multi-department files | Must match a department code in Skedyul, such as `BIT-CT`. |
| `employment_type` | Yes | Use exactly `full_time` or `part_time`. |
| `rank` | No | For example, Instructor, Assistant Professor, or Lecturer. |

Save/export the file as CSV UTF-8. Do not include passwords. The sample name, employee number, email, and phone are fictional. The importer creates active accounts and emails each temporary password to the address in the CSV. The recipient may use Gmail, Outlook, or a school email domain; the app has no recipient-domain restriction. If sending fails, an administrator gets a one-time fallback download. Each import is recorded in Admin Activity Logs with the file name, row totals, import and email counts, administrator, time, and IP address.
