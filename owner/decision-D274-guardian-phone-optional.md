# খসড়া সিদ্ধান্ত D274 — প্রতিষ্ঠান ছাত্র ভর্তি করালে অভিভাবকের মোবাইল নম্বর ঐচ্ছিক

> এজেন্টের খসড়া (2026-12-10), মালিকের চ্যাট-নির্দেশ ও উত্তর থেকে লেখা:
> "প্রতিষ্ঠানের শিক্ষক বা কর্মকর্তা ছাত্র-ছাত্রী ভর্তি করালে মোবাইল নাম্বার ঐচ্ছিক করো। পরে মোবাইল নাম্বার যুক্ত করা যাবে।"
> উত্তর: এক্সেল ইমপোর্টেও ঐচ্ছিক; ওয়েবসাইটের ভর্তির আবেদনে বাধ্যতামূলক থাকবে; নম্বর ছাড়া অভিভাবক অ্যাকাউন্ট ও SMS নেই, পরে নম্বর দিলে চালু।
> সারিটি `owner\approve-D274.ps1` যোগ করে (D273-এর পরে), সাথে guard-এর task তালিকায় GPH.1 — দুটি আলাদা commit।

## কেন সিদ্ধান্ত লাগছে
- `docs/database/schema.sql`-এ `students.guardian_phone` এখন `NOT NULL`। ঐচ্ছিক করতে ডেটাবেস বদলাতে হবে (নতুন migration), আর schema.sql সুরক্ষিত ফাইল।
- `docs/modules/student-import.md` ও `docs/modules/coaching-private-batch.md` বলে নম্বর বাধ্যতামূলক।
- অভিভাবকের অ্যাকাউন্ট (এক নম্বরে এক অভিভাবক) আর সব SMS এই নম্বরের উপর চলে।

## সারি (খসড়া)

| D274 | Guardian mobile number optional when the institution admits a student (owner, 2026-12-10) | Owner approved (2026-12-10). (1) When the institution admits a student itself - an admin, a staff member, or a teacher in department mode on `POST /students`, or a file import (`docs/modules/student-import.md`) - the guardian's mobile number is optional; when one is given it is still validated as a Bangladeshi mobile number. It can be added or changed later on the student's profile (`PUT /students/{id}`). (2) The public website admission application (`PublicAdmissionRequest`) and every other form keep their current rules; only the student's `guardian_phone` becomes optional. (3) Without a number no parent account is created and no SMS is sent for that student: every SMS path skips the student silently (never an error, never charged). When a number is added later, the existing rule creates or links the parent account (one parent per phone, siblings share it), exactly as a phone change does today. (4) Import: a row without a phone is accepted; duplicate detection then uses the student ID when given, otherwise name + batch, never an empty phone; two rows without a phone are never merged as one guardian. (5) Schema: `students.guardian_phone` becomes NULL by a new migration; existing rows are unchanged. Allowed under `Change-Request: D274` in the agent's task commit: that one column in `docs/database/schema.sql`, and the sentences in `docs/modules/student-import.md` and `docs/modules/coaching-private-batch.md` that call the guardian phone required. The guard task map entry for GPH.1 is the owner's commit. (6) Task GPH.1 (after STW.3): the validation rules, the migration, null-safe parent and SMS paths, the import, the admission and profile forms in bn and en without the required mark, and tests (admission without a phone, adding it later creates the parent link, SMS skipped without a phone, import without a phone, the public application still requires one). No new table, endpoint, package or release switch; D47 and the privacy rules unchanged. |
