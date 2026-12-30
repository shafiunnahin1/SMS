# Database Migration Order

## Migration Dependency Order
Foreign key dependency অনুযায়ী সঠিক ক্রম:

```bash
# Step 1: SaaS Layer (no dependencies)
php artisan make:migration create_subscription_plans_table
php artisan make:migration create_institutions_table
php artisan make:migration create_payments_table

# Step 2: Core (depends on institutions)
php artisan make:migration create_users_table
php artisan make:migration create_institution_departments_table
php artisan make:migration create_department_memberships_table
php artisan make:migration create_department_duties_table
php artisan make:migration create_department_duty_assignments_table
php artisan make:migration create_programs_table

# Step 3: Academic (depends on programs + users)
php artisan make:migration create_batches_table
php artisan make:migration create_teachers_table
php artisan make:migration create_subjects_table
php artisan make:migration create_students_table

# Step 4: Academic Activities (depends on students + teachers)
php artisan make:migration create_routines_table
php artisan make:migration create_exams_table
php artisan make:migration create_results_table
php artisan make:migration create_attendances_table
php artisan make:migration create_homeworks_table

# Step 5: Financial (depends on students + teachers)
php artisan make:migration create_fee_categories_table
php artisan make:migration create_fee_payments_table
php artisan make:migration create_expenses_table
# (R10) the old salary-payments migration was REMOVED - replaced by payroll_runs + payroll_items below
php artisan make:migration create_leave_applications_table

# Step 6: Communication (depends on users)
php artisan make:migration create_notices_table
php artisan make:migration create_messages_table
php artisan make:migration create_sms_logs_table
php artisan make:migration create_audit_logs_table

# Step 7: Extra Modules
php artisan make:migration create_books_table
php artisan make:migration create_book_issues_table
php artisan make:migration create_vehicles_table
php artisan make:migration create_transport_routes_table
php artisan make:migration create_route_stops_table
php artisan make:migration create_student_transport_table
php artisan make:migration create_hostels_table
php artisan make:migration create_hostel_rooms_table
php artisan make:migration create_hostel_allocations_table
php artisan make:migration create_online_classes_table
php artisan make:migration create_class_materials_table
php artisan make:migration create_tc_certificates_table

# Run all
php artisan migrate
```

## Seeder Execution Order
```bash
php artisan db:seed --class=PlanSeeder          # প্রথমে plans
php artisan db:seed --class=SuperAdminSeeder    # তারপর super admin
php artisan db:seed --class=DemoInstitutionSeeder    # demo institution + admin
php artisan db:seed --class=DemoDataSeeder      # demo students, classes, fees
```

---

## Additional Migrations (Revised — Extra Tables)
```bash
# Academic Year & Holiday
php artisan make:migration create_academic_years_table
php artisan make:migration create_holidays_table

# Student extras
php artisan make:migration create_student_documents_table
php artisan make:migration create_parent_student_table
php artisan make:migration add_extra_columns_to_users_table
  # fcm_token, must_change_password, notification_preferences, locale
  # failed_login_attempts, locked_until

# Batch capacity
php artisan make:migration add_max_capacity_to_batches_table

# Fee extras
php artisan make:migration create_fee_waivers_table
php artisan make:migration create_fee_structures_table
php artisan make:migration add_payment_extra_columns_to_fee_payments_table
  # payment_reference, payment_bank, payment_date, clearance_status

# Teacher assignment
php artisan make:migration create_teacher_subjects_table

# Exam extras
php artisan make:migration create_exam_seat_plans_table

# Subscription Invoice
php artisan make:migration create_subscription_invoices_table

# Academic Archive
php artisan make:migration create_archived_attendances_table

# Leave management
php artisan make:migration create_leave_types_table
php artisan make:migration create_leave_applications_table

# Soft deletes
php artisan make:migration add_soft_deletes_to_students_table
php artisan make:migration add_soft_deletes_to_teachers_table
php artisan make:migration add_soft_deletes_to_users_table
php artisan make:migration add_soft_deletes_to_notices_table
```

## Complete Migration Run Order (Final)
```bash
# Run all migrations in correct order:
php artisan migrate 2>&1 | grep -E "(Migrating|Migrated|Error)"

# To rollback:
php artisan migrate:rollback --step=5  # শেষ ৫টি undo

# Fresh start (wipe and re-seed):
php artisan migrate:fresh --seed
```

---

## Revision 4 — New Feature Migrations
```bash
# Fee Installment
php artisan make:migration create_fee_installment_plans_table
php artisan make:migration create_fee_installments_table

# Homework Submission
php artisan make:migration create_homework_submissions_table

# Online Exam / Quiz
php artisan make:migration create_online_exams_table
php artisan make:migration create_exam_questions_table
php artisan make:migration create_exam_attempts_table
php artisan make:migration create_exam_attempt_recordings_table   # D247 OQZ.4

# Student Extras
php artisan make:migration create_behavior_logs_table
php artisan make:migration create_student_health_records_table
php artisan make:migration create_certificates_table

# Institution Operations
php artisan make:migration create_visitor_logs_table
php artisan make:migration create_parent_meetings_table
php artisan make:migration create_alumni_table

# Auth
php artisan make:migration create_otp_tokens_table
php artisan make:migration create_institution_registrations_table
php artisan make:migration create_account_activation_requests_table
php artisan make:migration add_2fa_whatsapp_to_users_table

# Institution Branch Support
php artisan make:migration add_branch_columns_to_institutions_table

# Excel Import Log
php artisan make:migration create_student_import_logs_table
```

---

## Revision 5 — New Feature Migrations
```bash
# GPS Tracking
php artisan make:migration create_vehicle_locations_table
php artisan make:migration add_gps_columns_to_vehicles_table

# Scholarship
php artisan make:migration create_scholarships_table
php artisan make:migration create_scholarship_applications_table

# Events & Competitions
php artisan make:migration create_institution_events_table
php artisan make:migration create_event_registrations_table
php artisan make:migration create_event_results_table

# Teacher Training / CPD
php artisan make:migration create_training_programs_table
php artisan make:migration create_teacher_trainings_table

# Exam Extras
php artisan make:migration add_admit_card_columns_to_exams_table

# Institution Branding / Per-Institution Theme
php artisan make:migration add_branding_columns_to_institutions_table
php artisan make:migration create_institution_theme_logs_table

# AI Usage Tracking
php artisan make:migration create_ai_usage_logs_table
```

---

## Revision 6 — Migrations

**Core table গুলো (Step 1–3) `schema.sql`-এর বর্তমান `CREATE TABLE` থেকেই লিখুন** — `institutions` (type, enabled_modules, terminology, settings, sms_balance, onboarding_*), `subscription_plans` (institution_type, max_batches, sort_order), `users` (nullable email, username, composite unique), `programs`, `batches`, `students`, `teachers`, `subjects.is_optional`, `exams.batch_id/exam_type`, `attendances.batch_id`, `fee_payments.enrollment_id/batch_id`, `fee_structures.batch_id` সবই মূল migration-এ থাকবে; এগুলোর জন্য আলাদা `add_*` migration লাগবে না। নিচের গুলো নতুন table:

```bash
# Enrollment (after students + batches + academic_years)
php artisan make:migration create_enrollments_table

# Coaching
php artisan make:migration create_batch_teachers_table
php artisan make:migration create_teacher_payouts_table
php artisan make:migration create_admission_leads_table

# SMS credits
php artisan make:migration create_sms_credit_transactions_table

# Theme presets (before add_theme_preset_columns)
php artisan make:migration create_theme_presets_table
php artisan make:migration add_theme_preset_columns_to_institutions_table
  # theme_preset_id, layout_key, theme_tokens

# Custom domains
php artisan make:migration create_institution_domains_table
php artisan make:migration create_domain_purchases_table   # D281: buying a domain (CDM.3)
php artisan make:migration add_domain_type_to_sms_credit_transactions   # D281: ledger type `domain`

# Public site people (D286 WEB.1): founders / committee / former staff, successful students, parent comments; teachers.gender
php artisan make:migration add_gender_to_teachers_table
php artisan make:migration create_site_people_table
php artisan make:migration create_site_achievers_table
php artisan make:migration create_site_testimonials_table

# Class -> group -> section (D296 GRP.1)
php artisan make:migration create_academic_groups_table
php artisan make:migration add_has_groups_to_programs_table
php artisan make:migration add_group_id_to_batches_table
php artisan make:migration add_group_id_to_subjects_table   # D296 GRP.3: group subjects

# Exam groups (D297 EXG.1)
php artisan make:migration create_exam_groups_table
php artisan make:migration create_exam_group_programs_table   # D297: created in the same migration file as exam_groups
php artisan make:migration add_exam_group_id_to_exams_table  # exams.exam_group_id, start_time, end_time

# Academic years (D300 AY.1-AY.3)
php artisan make:migration place_sections_in_academic_years  # D300 AY.1: data placement, no schema change
php artisan make:migration create_year_students_table
php artisan make:migration create_roll_setups_table   # D300 AY.3
php artisan make:migration create_subject_groups_table   # D308 SGRP.1 (copies subjects.group_id)
php artisan make:migration create_admin_page_grants_table   # D312 DLG.1: admin menu pages granted to a teacher / accountant / staff member
php artisan make:migration add_access_to_admin_page_grants_table   # D322 ACC.1: view / edit per granted page (default edit)
php artisan make:migration create_portal_page_settings_table   # D322 ACC.7: student / parent portal pages off / view / respond
php artisan make:migration carry_department_duties_to_page_grants   # D322 ACC.9: department duties become admin page ticks (data only)
php artisan make:migration add_religion_to_subjects_table   # D314 REL.1: subjects.religion (a religion subject); students.religion free text mapped to keys
php artisan make:migration add_admission_states_to_year_students_table   # D317 NYA.1: place states, repeat source, promotion fields

# Teacher attendance (archived_attendances already listed above in "Academic Archive")
php artisan make:migration create_teacher_attendances_table

# Revision 6.2 — online fee payment (hybrid) and settlements
php artisan make:migration create_institution_payment_gateways_table
php artisan make:migration create_institution_payout_accounts_table
php artisan make:migration create_online_payments_table      # before fee_payments gets online_payment_id? no FK is declared, so order is free
php artisan make:migration create_settlements_table
  # R6.2 also adds columns INSIDE existing create migrations: institutions.sms_sender_*, sms_logs.sender_id/fallback_used/error,
  # notices.is_public, programs.is_public/public_description, admission_leads.guardian_name/email/current_class/message/interested_batch_id/ip_hash,
  # fee_payments.online_payment_id

# Revision 6.3 — exam subjects (schedule + per-exam marks); also adds results.component_marks/percentage/is_pass + unique_result inside the results migration
php artisan make:migration create_exam_subjects_table

# Revision 6.5 - report card summaries (was only in docs/modules/report-cards.md); also adds teachers allowances, online_classes/class_materials.description, results.teacher_remarks inside their create migrations
php artisan make:migration create_report_card_summaries_table

# Revision 7 - consent records (children's data); also adds users.failed_login_attempts/locked_until, soft-delete columns (students, teachers, users, notices, homeworks, class_materials), students.anonymized_at, admission_leads.consented_at inside their create migrations
php artisan make:migration create_consents_table
php artisan make:migration add_session_metadata_to_personal_access_tokens_table   # device VARCHAR(120) NULL, ip_hash CHAR(64) NULL

# Revision 10 - advanced academics, staff & payroll (FK order matters)
php artisan make:migration create_result_sheets_table
php artisan make:migration create_final_results_table
php artisan make:migration create_due_block_exemptions_table
php artisan make:migration create_period_attendances_table
php artisan make:migration create_routine_blocks_table
php artisan make:migration create_substitutions_table
php artisan make:migration create_leave_substitution_slots_table        # D200 SUBL.1 (2026_11_09_000003; parents' tenant identity keys in 2026_11_09_000002)
php artisan make:migration create_leave_substitution_operations_table   # D200 SUBL.1
php artisan make:migration create_leave_substitution_events_table       # D200 SUBL.1
php artisan make:migration create_teacher_feature_overrides_table       # D205 PERM.1: per-teacher exceptions to the teacher feature switches
php artisan make:migration create_memo_files_table                    # D210 MEMO.1
php artisan make:migration create_memo_numbers_table                  # D210 MEMO.1
php artisan make:migration create_official_letters_table              # D210 LTR.1
php artisan make:migration create_student_leave_requests_table
php artisan make:migration create_staff_members_table
php artisan make:migration create_staff_mapping_reviews_table   # D101 (shipped in 2026_10_17_000002 together with the institutions switch columns)
php artisan make:migration create_staff_attendances_table
php artisan make:migration create_salary_components_table
php artisan make:migration create_salary_revisions_table
php artisan make:migration create_salary_structures_table
php artisan make:migration create_salary_structure_lines_table
php artisan make:migration create_salary_pay_accounts_table
php artisan make:migration create_bonus_schemes_table
php artisan make:migration create_salary_advances_table
php artisan make:migration create_salary_adjustments_table
php artisan make:migration create_payroll_runs_table
php artisan make:migration create_payroll_items_table
php artisan make:migration create_provident_fund_entries_table
# column additions folded into their create migrations: leave_applications (user_id NULL, staff_id), exam_subjects (entry_deadline, locked_at, locked_by),
# teachers (leaving_date), teacher_payouts (payroll_item_id), expenses (payment_method, source, payroll_run_id),
# admission_leads (application_no + unique), certificates/tc_certificates (revoked_at), routine_blocks (shift), vouchers (unique source index),
# R14 performance indexes (27) are folded into the create_* migrations of their tables (docs/database/schema.sql, section R14),
# visitor_logs (department, photo), parent_meetings (parent_response_at), alumni (address, profile_photo), event_results (remarks), fee_payments (reverses_id)

# Revision 11 - finance, store, devices, platform ops, public plus, madrasa, insights, admission, migration, accounting, donations (FK order = schema.sql order)
php artisan make:migration create_cash_book_closings_table
php artisan make:migration create_fee_refunds_table
php artisan make:migration create_inventory_items_table
php artisan make:migration create_inventory_movements_table
php artisan make:migration create_attendance_devices_table
php artisan make:migration create_person_credentials_table
php artisan make:migration create_device_punches_table
php artisan make:migration create_support_tickets_table
php artisan make:migration create_support_ticket_messages_table
php artisan make:migration create_coupons_table
php artisan make:migration create_coupon_redemptions_table
php artisan make:migration create_platform_settings_table
php artisan make:migration create_impersonation_sessions_table
php artisan make:migration create_tenant_exports_table
php artisan make:migration create_gallery_albums_table
php artisan make:migration create_gallery_items_table
php artisan make:migration create_site_posts_table
php artisan make:migration create_lead_payments_table
php artisan make:migration create_hifz_records_table
php artisan make:migration create_wallet_recharge_requests_table   # D218 WAL.1
php artisan make:migration add_mess_to_hostels_table   # D233 HST.3: mess mode, fee, rates, weights; allocation with_mess
php artisan make:migration create_hostel_meal_offs_table   # D233 HST.3
php artisan make:migration create_hostel_mess_bazar_table   # D233 HST.3
php artisan make:migration create_hostel_mess_months_table   # D233 HST.3
php artisan make:migration create_hostel_mess_bills_table   # D233 HST.3
php artisan make:migration create_hostel_visitors_table   # D233 HST.4
php artisan make:migration create_hostel_attendance_table   # D233 HST.4
php artisan make:migration create_user_wallets_table   # D218 WAL.3 (one migration file creates user_wallets and user_wallet_transactions)
php artisan make:migration create_user_wallet_transactions_table
php artisan make:migration create_syllabus_units_table
php artisan make:migration create_lesson_plans_table
php artisan make:migration create_syllabus_coverage_table
php artisan make:migration create_risk_flags_table
php artisan make:migration create_admission_cycles_table
php artisan make:migration create_admission_draws_table
php artisan make:migration create_import_jobs_table
php artisan make:migration create_import_rows_table
php artisan make:migration create_notice_receipts_table
php artisan make:migration create_sms_templates_table
php artisan make:migration create_sms_campaigns_table
php artisan make:migration create_fee_reminder_students_table   # D377 DUE.2
php artisan make:migration create_ledger_accounts_table
php artisan make:migration create_vouchers_table
php artisan make:migration create_voucher_lines_table
php artisan make:migration create_budgets_table
php artisan make:migration create_budget_lines_table
php artisan make:migration create_donors_table
php artisan make:migration create_donation_funds_table
php artisan make:migration create_donation_campaigns_table
php artisan make:migration create_donations_table
# Question bank & quiz (D65/D66, docs/modules/question-bank.md - task QB.0; 3 grouped migrations 2026_10_11_00000{1,2,3}_qb_*)
2026_10_13_000001_qb_d74_metadata_defaults — add `und` and `mixed` defaults to `qb_questions`; existing rows are preserved (D74)
php artisan make:migration create_qb_class_levels_table
php artisan make:migration create_qb_subjects_table
php artisan make:migration create_qb_class_level_subject_table
php artisan make:migration create_qb_chapters_table
php artisan make:migration create_qb_chapter_class_level_table
php artisan make:migration create_qb_topics_table
php artisan make:migration create_qb_question_types_table
php artisan make:migration create_qb_questions_table
php artisan make:migration create_qb_question_options_table
php artisan make:migration create_qb_creative_parts_table
php artisan make:migration create_qb_question_stimuli_table
php artisan make:migration create_qb_question_items_table
php artisan make:migration create_qb_question_class_level_table
php artisan make:migration create_qb_question_occurrences_table
php artisan make:migration create_qb_question_revisions_table
php artisan make:migration create_qb_media_table
php artisan make:migration create_qb_media_links_table
php artisan make:migration create_qb_concepts_table
php artisan make:migration create_qb_resources_table
php artisan make:migration create_qb_prices_table
php artisan make:migration create_qb_price_rules_table
php artisan make:migration create_qb_unlocks_table
php artisan make:migration create_qb_student_orders_table
php artisan make:migration create_qb_student_unlocks_table
php artisan make:migration create_qb_writer_earnings_table
php artisan make:migration create_qb_writer_wallets_table
php artisan make:migration create_qb_writer_wallet_txns_table
php artisan make:migration create_qb_withdrawal_requests_table
php artisan make:migration create_qb_papers_table
php artisan make:migration create_qb_paper_sections_table
php artisan make:migration create_qb_paper_items_table
php artisan make:migration create_qb_quiz_packages_table
php artisan make:migration create_qb_quizzes_table
php artisan make:migration create_qb_quiz_questions_table
php artisan make:migration create_qb_student_package_access_table
php artisan make:migration create_qb_quiz_attempts_table
php artisan make:migration create_qb_import_map_table      # D69 (QB.11): qbank row → row here, for qb:import-from-qbank
2026_10_18_000005_create_qb_graph_datasets_table.php       # D115: platform graph datasets
2026_10_21_000001_create_qb_flexible_curriculum.php        # D138/D139: versioned language curriculum and optional source fields
# D188: tables migrated in R2.1 -> D187 whose migration file is not named create_<table>_table (one line per table: create_<table>_table -> file)
# create_ai_answer_bank_table                     -> migration 2026_10_25_000001
# create_ai_answer_reveals_table                  -> migration 2026_10_25_000003
# create_ai_attachments_table                     -> migration 2026_11_02_000001
# create_ai_conversations_table                   -> migration 2026_10_25_000001
# create_ai_help_articles_table                   -> migration 2026_10_31_000001
# create_ai_messages_table                        -> migration 2026_10_25_000001
# create_ai_reviews_table                         -> migration 2026_10_25_000001
# create_exam_mark_submissions_table              -> migration 2026_10_24_000004
# create_exam_papers_table                        -> migration 2026_10_24_000001
# create_exam_result_sms_table                    -> migration 2026_10_24_000003
# create_institution_module_subscriptions_table   -> migration 2026_11_04_000001
# create_learner_profiles_table                   -> migration 2026_10_26_000003
# create_module_prices_table                      -> migration 2026_11_04_000001
# create_qb_blueprint_items_table                 -> migration 2026_10_19_000005
# create_qb_blueprints_table                      -> migration 2026_10_19_000005
# create_qb_curriculum_nodes_table                -> migration 2026_10_21_000001
# create_qb_curriculum_version_class_level_table  -> migration 2026_10_22_000001
# create_qb_curriculum_versions_table             -> migration 2026_10_21_000001
# create_qb_exam_batches_table                    -> migration 2026_10_27_000001
# create_qb_import_batches_table                  -> migration 2026_10_19_000001
# create_qb_import_records_table                  -> migration 2026_10_19_000001
# create_qb_omr_forms_table                       -> migration 2026_10_19_000006
# create_qb_omr_scans_table                       -> migration 2026_10_19_000007
# create_qb_paper_folders_table                   -> migration 2026_10_19_000003
# create_qb_paper_revisions_table                 -> migration 2026_11_03_000001
# create_qb_paper_variants_table                  -> migration 2026_10_19_000004
# create_qb_practice_attempts_table               -> migration 2026_10_29_000001
# create_qb_question_curriculum_nodes_table       -> migration 2026_10_21_000001
# create_qb_student_scope_access_table            -> migration 2026_10_28_000001
# create_staff_attendance_grants_table            -> migration 2026_11_01_000001
# create_subscription_invoice_lines_table         -> migration 2026_11_04_000001
# column additions folded into their create migrations: settlements, online_payments (student_id/parent_user_id now NULL), payments (method += coupon), subscription_invoices,
# teachers, institution_events, users, subjects, programs, batches, expenses, certificates, tc_certificates, notices, sms_logs, admission_leads

# Per-institution unique indexes
php artisan make:migration add_institution_unique_indexes
  # tc_certificates(institution_id, tc_number), certificates(institution_id, certificate_no)
```

Table count: **104** (`grep -c "CREATE TABLE" schema.sql`)। `add_max_capacity_to_batches_table` আর লাগবে না — `max_capacity` এখন `batches`-এর মূল definition-এ আছে।

## Laravel Framework Tables (NOT in schema.sql — generate with artisan)
`schema.sql` শুধু business table রাখে। নিচের table Laravel নিজে বানায়; Step 1.1-এ `migrate` চালানোর আগে এগুলো generate করুন:
```bash
php artisan install:api            # personal_access_tokens (Sanctum)
php artisan make:notifications-table   # notifications — in-app notification (NotificationService uses $user->notify())
php artisan make:queue-table && php artisan make:queue-failed-table   # jobs, job_batches, failed_jobs
```
Cache ও session Redis-এ, তাই table লাগে না। `notifications` table-এ `institution_id` নেই — notifiable (`users`) দিয়ে scoped; query সবসময় `auth()->user()->notifications()` দিয়ে, `DatabaseNotification::all()` কখনো নয়।

## D81 — R3.1 expense ledger

The new expenses create migration includes the existing schema ALTER fields and D81 nullable reversal/replacement references, unique_expenses_inst_id, unique_expenses_reversal, unique_expenses_replacement, fk_expenses_reversal and fk_expenses_replacement. Composite self-FKs enforce tenant-bound references. Nullable reference keys allow many ordinary entries (D81); no deleted_at. Approved tenant purge deletes ledger children before parents.

## D82 — R3.2 cashbook revision ledger

`2026_10_15_000001_create_cash_book_closings_table.php` implements the authoritative cashbook schema, including unsigned revision and unique_cash_day_revision (institution_id,date,revision). Close/reopen/reclose append snapshots under the institution row lock shared with cash fee/expense writes. Old snapshots remain immutable; approved tenant purge removes all target-tenant revisions. First opening is manual, later opening derives from preceding counted cash (expected fallback); no future dates or gaps. This documents implementation only; application/demo database migration requires separate owner authorization.

## D90 — activation foundation order

Create users and otp_tokens, the composite users(id,institution_id) identity key, then institution_registrations and account_activation_requests in new append-only migrations. Registration review/activation state and OTP purpose/owner/generation qualification are service rules, not proven by FK existence. Existing migrations and app/demo DB remain untouched in the canonical-contract phase. Department purge is child-first; purge activation requests before otp_tokens/users and registrations before users/institutions.

## D268 / D269 — RM mobile app (spec only; built only by an owner-approved RM plan task)

```bash
php artisan make:migration create_mobile_devices_table
php artisan make:migration create_mobile_sync_operations_table
php artisan make:migration create_sync_conflicts_table
php artisan make:migration create_presence_networks_table
php artisan make:migration create_presence_events_table
php artisan make:migration create_presence_gaps_table
php artisan make:migration create_transport_trips_table
php artisan make:migration create_transport_boardings_table
php artisan make:migration add_driver_user_id_to_vehicles_table      # + users.role driver (ENUM change in a new migration, G6)

# Fee counter (D324): boy/girl class amounts (FEE.1), an earlier receipt's balance carried to a new receipt (FEE.2), the receipt's QR link (FEE.4)
php artisan make:migration add_gender_to_fee_structures_table
php artisan make:migration create_fee_receipt_carries_table
php artisan make:migration create_fee_receipt_links_table

# D325 RCT.3: a cancelled / corrected receipt (purge before fee_payments)
php artisan make:migration create_fee_receipt_cancellations_table
# D325 RCT.4: the next due date printed on a receipt with a balance left
php artisan make:migration add_next_due_date_to_fee_payments_table
```
`vehicle_locations` (Revision 5, not built yet) is created in its D268 redesign (`trip_id`, `source`, `sent_by`, ...); `consents.type` is VARCHAR, so `location` needs no migration. Tenant purge order: `vehicle_locations`, `transport_boardings` before `transport_trips`; `sync_conflicts`, `presence_events` before `mobile_sync_operations` before `mobile_devices`.

## D378 — push in the browser

```bash
php artisan make:migration add_web_to_mobile_devices_platform      # WPUSH.1: ENUM gains `web`
php artisan make:migration create_platform_push_devices_table         # WPUSH.3: browsers of the platform's own people (no institution_id)
```

## D276 — RM sync `updated_at` (amends D273 (4))

```bash
php artisan make:migration add_sync_updated_at_to_twelve_tables
```
One migration adds `updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` and index `idx_<table>_sync (institution_id, updated_at)` to `programs`, `batches`, `subjects`, `students`, `attendances`, `exams`, `exam_subjects`, `results`, `notices`, `fee_categories`, `fee_structures`, `cash_book_closings`. MySQL keeps the value on every write; no model manages it.

## D350 — page guides

```bash
php artisan make:migration create_page_guides_table
php artisan make:migration create_guide_dismissals_table   # both are in one migration file (2027_01_20_000001)
```
`page_guides` is platform-level (no `institution_id`, super admin edits, version raised on every save); `guide_dismissals` is per user and page, tenant scoped (purge before `users`).

## D351 — rolls per class + group

```bash
php artisan make:migration add_group_to_roll_setups
```
Adds `roll_setups.academic_group_id` (NULL = the whole class) and the stored `group_key`; the unique key becomes `(academic_year_id, program_id, group_key)`. Existing setups and saved rolls are unchanged.

## Design-only tables (D98/D99)

None remain. D200 (SUBL.1, 2026-11-09) deployed the three leave-substitution tables that D98/D99 had kept design-only; they are listed with the operational tables, and the inventory markers were removed from schema.sql. The institution export does not carry them (docs/API.md D199).

## D357 — cash book period close

```bash
php artisan make:migration create_cash_book_periods_table   # 2027_01_22_000001
```
`cash_book_periods` is tenant scoped and append-only (D32): a close row, and a later `reopen` row (`reverses_id`) to undo it. Purged with the cash book history.

## D379 — privacy policy and terms of an institution

```bash
php artisan make:migration create_institution_legal_texts_table   # D379 LGL.1
```
Tenant scoped; purge before `users`.

```bash
php artisan make:migration add_issued_password_to_users   # D381 STPW.1
```
Nullable, encrypted; never exported.

```bash
php artisan make:migration add_attendance_phone_to_mobile_devices     # D383 WIFI.1
php artisan make:migration scope_attendance_key_to_institution           # D383 WIFI.1, D12
```
The three presence tables listed under RM above were brought forward: one migration, `2027_02_03_000001`, makes them. Tenant scoped; purge `presence_gaps`, `presence_events`, `presence_networks` before `mobile_devices` and `users`. `presence_events.mobile_sync_operation_id` has no foreign key until RM creates `mobile_sync_operations`. The key hash, the salt and the routers' last public addresses are never exported.

```bash
php artisan make:migration create_staff_attendance_requests_table   # D383 WIFI.6
```
Tenant scoped; purge before `teachers`, `staff_members` and `users`.

```bash
# D387 QBL.1: one migration, 2027_02_13_000001_create_the_question_lists_of_students
php artisan make:migration create_qb_student_lists_table
php artisan make:migration create_qb_student_list_items_table
php artisan make:migration create_qb_question_reads_table
php artisan make:migration add_a_reading_time_to_the_question_lists   # D387 QBL.2: remind_at, remind_days and an index on qb_student_lists
# D387 QBL.3: one migration, 2027_02_15_000001_create_the_comments_on_questions
php artisan make:migration create_qb_question_comments_table
php artisan make:migration create_qb_question_comment_reports_table
php artisan make:migration tell_the_question_bank_guides_about_comments   # D387 QBL.3: data only, guide texts nobody has edited
```
Tenant scoped; purge before `users`. The questions themselves are platform rows.

```bash
# D390 GIFT.2: one migration, 2027_02_16_000001_add_the_gift_balance_and_gift_coupons (and gift_balance on institutions and user_wallets, gift_amount on payments)
php artisan make:migration create_wallet_gift_transactions_table
php artisan make:migration create_wallet_gift_coupons_table
php artisan make:migration create_wallet_gift_redemptions_table
php artisan make:migration tell_the_wallet_guides_about_gift_money   # D390 GIFT.2: data only, guide texts nobody has edited
```
`wallet_gift_coupons` are platform rows (no `institution_id`); the other two are tenant scoped and purged before `user_wallets`.

```bash
php artisan make:migration create_wallet_welcome_offers_table   # D390 GIFT.3: platform rows (no institution_id)
```

```bash
php artisan make:migration add_soft_grey_theme_preset   # D385 SOFT.1: data only, one row when it is missing
php artisan make:migration update_the_my_attendance_page_guides   # D383 WIFI.2: data only, three guide texts nobody has edited
php artisan make:migration update_the_weekly_holiday_page_guides   # D386 HRS.1: data only, two guide texts nobody has edited
php artisan make:migration update_the_hours_page_guides   # D386 HRS.2: data only, two guide texts nobody has edited
php artisan make:migration update_the_sms_settings_page_guide   # D386 WAKE.1: data only, two guide texts nobody has edited (SMS settings, router page)
php artisan make:migration update_the_browser_attendance_page_guides   # D383 WIFI.3: data only, four guide texts nobody has edited
```

```bash
php artisan make:migration add_teachers_institution_type   # D390 TCH.1: institutions.institution_type gains `teachers`
```

```bash
php artisan make:migration create_qb_teacher_unlocks_table   # D390 TCH.2: and qb_writer_earnings.source gains `teacher_unlock`
php artisan make:migration tell_the_teacher_question_bank_guides_about_the_own_wallet   # D390 TCH.2: data only, guide texts nobody has edited
```
Tenant scoped (the `teachers` platform institution only); purged before `users`; not exported.

```bash
php artisan make:migration add_draft_to_leave_applications_status   # D366 LCR.1: leave_applications.status gains `draft`
php artisan make:migration add_cover_assigned_to_leave_substitution_events   # D366 LCR.2: leave_substitution_events.event_type gains `cover_assigned`
php artisan make:migration tell_the_leave_guides_about_drafts_and_requests   # D366 LCR.3: page_guides texts of teacher/leave and teacher/substitutions (no schema change)
php artisan make:migration tell_the_approver_guides_about_the_cover_plan   # D366 LCR.4: page_guides texts of admin/hr/leave and admin/academic/substitutions (no schema change)
php artisan make:migration tell_the_leave_guides_about_the_leave_days   # D393 LVF.1: page_guides texts of teacher/leave and admin/hr/leave (no schema change)
php artisan make:migration add_leave_address_to_leave_applications   # D393 LVF.2: leave_applications.leave_address VARCHAR(255) NULL
php artisan make:migration tell_the_leave_guides_about_the_leave_address   # D393 LVF.2: page_guides texts of teacher/leave and admin/hr/leave (no schema change)
php artisan make:migration tell_the_leave_guides_about_the_application_paper   # D393 LVF.3: page_guides texts of teacher/leave and admin/hr/leave (no schema change)
```
