# খসড়া সিদ্ধান্ত D322 — "ব্যক্তির দায়িত্ব" পাতা শুধু পাতার অনুমতি: দেখা / সম্পাদনা, মেন্যুতে সরাসরি

> এজেন্টের খসড়া (2026-12-14)। এজেন্ট এটি অনুমোদন করেনি এবং `docs/LOCKED-DECISIONS.md`-এ যোগ করেনি।
> [ক]/[খ] চিহ্নিত জায়গায় মালিকের পছন্দ লাগবে।

## মালিক যা চেয়েছেন (2026-12-14, `/admin/access`-এর স্ক্রিনশট সহ)
"এই পেজে শুধু মাত্র মেন্যু দেখানো এবং পাতায় কাজ করার অনুমোতি থাকবে … পাতায় (এডিটর/ভিউয়ার) এর পারমিশন দেওয়া যাবে … এডমিনের যত পাতা আছে সেখানে যে কেউকে সব গুলোর দায়িত্ব দিতে পারবে। 'সব শিক্ষকের জন্য (টিক = চালু)' প্রয়োজন নেই। 'বিভাগে যোগ করুন' প্রয়োজন নেই … পারমিশন দেওয়ার পরও মেন্যু দেখাচ্ছে না।"

পরে (2026-12-14) মালিক আরও বললেন: "এডমিন যেভাবে কাজ করবে শিক্ষক/কর্মকর্তা/কর্মচারী একই স্ট্রাকচারে কাজ করে। … চেক বক্স মার্কিং ছাড়া কোনো মেন্যু দেখাবে না। যদি সব মেন্যু মাক করা হয় তাহলে সব দেখাবে, আর যাদি একটিও মার্ক করা না হয় তাহলে একটিও মেন্যু দেখাবে না। আর নতুন একাউন্ট খুললে ডিফল্ট কিছু মার্ক করা থাকবে।"

## এখন যা আছে (D312, কোডে চালু)
- পাতায় চারটি অংশ: (১) সব শিক্ষকের কাজ চালু/বন্ধ (D205), (২) পাতার টিক (D312), (৩) একজন শিক্ষকের কাজ আলাদা করে চালু/বন্ধ (D205), (৪) বিভাগে যোগ (D206)।
- পাতার টিক মানে পুরো অ্যাডমিন অধিকার (দেখা ও বদলানো দুটোই); "শুধু দেখা" নেই।
- টিক পাওয়া মানুষ নিজের মেন্যুর শেষে **একটি** "অ্যাডমিন প্যানেল" লেখা পায়; তাতে চাপলে তবে টিক দেওয়া পাতাগুলো দেখা যায়। পাতাগুলো তার নিজের মেন্যুতে সরাসরি আসে না। আপনি সম্ভবত এটাকেই "মেন্যু দেখাচ্ছে না" দেখেছেন।
- কয়েকটি পাতা কখনো দেওয়া যায় না (D312 (4)): সাবস্ক্রিপশন ও পেমেন্ট, ডোমেইন, অ্যাকাউন্ট ও পাসওয়ার্ড, এই অনুমতি পাতা, ডেটা রপ্তানি, প্রতিষ্ঠান মোছা।

## সারি (খসড়া)

| D322 | The person page grants admin pages only, each as view or edit, and granted pages show directly in the person's menu (owner, 2026-12-14; amends D312 (2)(3)(5), hides the D205/D206 sections from `/admin/access`) | Owner approved (2026-12-14). (1) `/admin/access` shows only: the person picker and the admin menu tree; for every page the admin picks none / view (দেখা) / edit (সম্পাদনা); a group or "all pages" sets all its pages at once. The "all teachers" switches, the per-teacher feature switches and "add to department" leave this page (their code and data stay; current values keep working; every teacher feature stays as it is now). (2) New column `admin_page_grants.access` `view`/`edit` (default `edit`, so today's grants keep full rights; migration + schema.sql). View: only GET routes of that page (plus the existing read-only lookups); any write is 403 `page_view_only`; the page hides its add/edit/delete buttons. Edit: as D312 (3) today. (3) Menu: a teacher / officer (accountant) / staff member works in the admin layout and menu; the menu holds exactly the granted pages under the admin group names (all ticked = the whole admin menu, none ticked = no page menu, only profile / password / logout). Their old role menus (teacher, staff, department) are no longer shown; the pages stay in the code. Opening a page works as D312 (3) with the header. (3a) A new teacher / accountant / staff account starts with the default pages [খ]; the admin can change them at once. (4) [ক] Pages never grantable stay as D312 (4) / or: every admin page can be granted except the grant page itself. (5) Tests: view cannot write, edit can, none is 403, menu shows exactly the granted pages, old grants read as edit, other institution untouched. (6) Tasks ACC.1 (column, view/edit on the server), ACC.2 (page: only the tree with none/view/edit), ACC.3 (pages in the person's own menu). |

## আপনার কাছে প্রশ্ন
- **[ক] কোন পাতা কাউকে দেওয়া যাবে না?**
  - প্রস্তাব (নিরাপদ): আগের মতো। সাবস্ক্রিপশন/পেমেন্ট, ডোমেইন, অ্যাকাউন্ট-পাসওয়ার্ড, এই অনুমতি পাতা, ডেটা রপ্তানি আর প্রতিষ্ঠান মোছা শুধু আপনার (admin) থাকবে। কারণ এগুলো দিয়ে টাকা খরচ হয়, অন্যের পাসওয়ার্ড বদলানো যায় বা অন্যকে অনুমতি দেওয়া যায়।
  - অথবা: শুধু "এই অনুমতি পাতা" বাদে সব পাতা দেওয়া যাবে।
- **[খ] নতুন account খুললে কোন পাতা আগে থেকে টিক থাকবে?** প্রস্তাব (সবই "দেখা"/"সম্পাদনা" বদলানো যায়):
  - শিক্ষক: ড্যাশবোর্ড, উপস্থিতি (সম্পাদনা), পরীক্ষা ও ফলাফল (সম্পাদনা), রুটিন (দেখা), নোটিশ (দেখা), ছুটি (সম্পাদনা)।
  - কর্মকর্তা (হিসাবরক্ষক): ড্যাশবোর্ড, ফি আদায় (সম্পাদনা), বকেয়া (দেখা), আয়-ব্যয় (সম্পাদনা), নোটিশ (দেখা)।
  - কর্মচারী: ড্যাশবোর্ড, নোটিশ (দেখা)।
- **জরুরি সতর্কতা:** অ্যাডমিনের পাতা পুরো প্রতিষ্ঠানের তথ্য দেখায়। এখন শিক্ষক শুধু নিজের ক্লাসের হাজিরা/নম্বর দেখেন; নতুন নিয়মে "উপস্থিতি" টিক পেলে তিনি **সব ক্লাসের** হাজিরা দেখবেন ও বদলাতে পারবেন। এটা মেনে নিচ্ছেন কি না জানান।
