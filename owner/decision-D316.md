# D316 — খসড়া: একটি শাখার সবার ধর্ম একসাথে দেওয়া

লাইভে গুনে দেখা গেছে ৯৪৪ জন শিক্ষার্থীর কারোরই ধর্ম দেওয়া নেই, আর D314-এর পর ধর্ম ছাড়া কেউ ধর্ম-বিষয়ে আসে না। মালিক প্রস্তাবে "ঠিক আছে" বলেছেন।

## সারি

| D316 | Set religion for a whole section (owner, 2026-12-13) | Owner approved (2026-12-13, "ঠিক আছে" to the proposal after the live count showed all 944 students without religion): (1) the section page (BatchDetail) gets a "ধর্ম দিন" button beside the 4th-subject one (D310), admin only; (2) it lists the active members with a religion select each (D314 keys), a "give to all" select + button, and a filter "only those without religion"; (3) save sends only changed rows, one PUT /students/{id} {religion} each (existing endpoint and validation), in order, stopping at the first error with the student's name; (4) the section students list (GET /batches/{id}/students) also returns each member's religion; (5) no new table, column or endpoint. Task REL.2 after REL.1. |
