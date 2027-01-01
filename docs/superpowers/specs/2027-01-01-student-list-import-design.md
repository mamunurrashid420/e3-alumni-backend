# Batch-wise Student List: Excel upload

Approved by the user 2027-01-01. Part 4 of the 2026-12-29 feedback round. Reverses the November "export only" decision for
this list only.

**Why:** the association wants to fill whole batches from Excel instead of typing ex-students one at a time.

## What the admin does
1. Downloads a template: the Add ex-student fields without the photo, dropdowns for fixed values, text mobile column,
   a second sheet that explains each column. Only the name and an SSC or JSC year are required.
2. Uploads the filled file. Nothing is saved; a report shows rows ready, rows with mistakes, and repeats.
3. Adds the ready rows, in one transaction. Rows with mistakes can be downloaded as a file with a Problem column,
   fixed, and uploaded again.

## Rules
- A row passes the same rules as the Add ex-student form (`StoreExStudentRequest`).
- Same person = same name and batch, unless both father's names or both mobiles are known and differ.
- Skipped unless the admin ticks "Add anyway": already on the list, already a member (also by mobile number), or the
  same person as an earlier row in the file.
- An upload only adds. It never changes, links or deletes anyone.
- At most 2,000 people and 5 MB a file, .xlsx only. Columns that are not in the template are named in the report.

## Approaches
- **A (picked):** add the good rows, hand back the wrong ones. One typo does not hold up a batch.
- **B:** add nothing until every row is right. Simpler, but one bad row blocks the file.

## Builder's calls
- Stateless: the browser sends the same file to check and to add, and the server checks it again each time. No stored
  uploads, no table, and a repeated request finds its own rows already on the list.
- `StudentListWorkbook` reads and writes the Excel files; `StudentListImport` decides what each row is.
