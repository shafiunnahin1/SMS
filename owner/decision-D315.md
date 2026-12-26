# D315 — খসড়া: শিক্ষার্থীর একটিই ফর্ম (মালিকের অনুমোদনের জন্য)

এখন ছাত্রের তথ্য দুই জায়গায় আছে: "প্রোফাইল" ট্যাব (নাম, আইডি, ফোন, লিঙ্গ, ধর্ম, ঠিকানা …) আর "ভর্তি ফর্মের তথ্য" ট্যাব (D294: ইংরেজি নাম, বাবা-মায়ের তথ্য, স্থায়ী ও বর্তমান ঠিকানা …)। কিছু তথ্য দুই জায়গাতেই আছে, যেমন ঠিকানা (পুরনো `address` আর নতুন `present_address` / `permanent_address`)।

## সারি

| D315 | One student form with marked required fields (owner, 2026-12-13; amends D294 (1) "no new field is required") | Owner asked (2026-12-13, with screenshots of the two tabs). (1) The student profile and the admission-form tab become ONE form (same page for add and edit; admin, teachers and staff as D294 (2)), in sections: student, parents, guardian, address, previous study, siblings. The old single-line `address` is shown only when it has a value and no present address (nothing is deleted). (2) Required, marked with *: student name (Bangla), gender, religion (D314 keys), guardian phone, and the class/section on admission (as now). Old students without gender or religion must get them the next time their form is saved; the list shows how many are missing. (3) Fields with a fixed set of answers become choices, so one choice serves both languages: gender, religion, blood group, marital status, nationality (Bangladeshi preset, "other" opens a box), guardian (father / mother / other), study group. (4) Names have two boxes side by side, Bangla and English (student, father, mother); every other text box is one box. (5) Numbers (phones, incomes, counts, roll, registration) are typed in Bangla or English digits; they are saved in English digits and shown in the reader's language (no second box). (6) Address: present address first; a tick "permanent address is the same" copies it into the permanent address and keeps them equal until unticked. (7) "যে প্রতিষ্ঠানে পড়ে" (`studying_at`) shows only for coaching centres and private batches, not schools or colleges. (8) No new column; validation changes in StoreStudentRequest / UpdateStudentRequest / StudentAdmissionForm; labels via t() bn/en. Tasks SF.1 (server: required fields, digit normalising, address copy rule) and SF.2 (the one form), after REL.1. |

## আপনার বাছাই চাই

- **ক) একটি ফর্ম, নামের জন্য পাশাপাশি দুটি ঘর (বাংলা | English)।** আমার সুপারিশ এটাই। বাকি সব এক ঘরেই থাকবে। বাছাই করা উত্তর আর নম্বর সিস্টেম নিজেই দুই ভাষায় দেখাবে।
- **খ) আলাদা দুটি ফর্ম, একটি বাংলা আর একটি ইংরেজি।** এতে কাজ দ্বিগুণ, আর দুটো ফর্মের তথ্য মেলাতে ভুল হওয়ার ঝুঁকি থাকে।

আর বলে দিন:
- বাধ্যতামূলক তালিকায় (নাম, লিঙ্গ, ধর্ম, অভিভাবকের ফোন, শ্রেণি) আর কিছু যোগ করবেন কি না। যেমন জন্মতারিখ বা বাবার নাম।
