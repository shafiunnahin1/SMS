# খসড়া সিদ্ধান্ত D281: প্রতিষ্ঠান ডোমেইন পাতা থেকেই নতুন ডোমেইন কিনবে (Cloudflare Registrar, ওয়ালেট থেকে টাকা)

> এজেন্টের খসড়া (2026-12-11)। CDM.2-এর পর মালিক চাইলেন: ".bd ছাড়া বাকিগুলো এখান থেকেই রেজিস্ট্রেশন করা যাবে, Cloudflare থেকে ডোমেইন কেনা হবে।" স্পেক আর D270 ধরে নেয় যে ডোমেইন প্রতিষ্ঠান বাইরে থেকে আগেই কিনে এনেছে। তাই এটি নতুন কাজ, আর এর জন্য এই সিদ্ধান্ত লাগে। মালিকের উত্তর (চ্যাট):
> - টাকা কাটা হবে প্রতিষ্ঠানের ওয়ালেট থেকে।
> - দাম হবে Cloudflare-এর দাম আর মালিকের ফি।
> - Super Admin-এর অনুমোদন লাগবে না; প্রতিষ্ঠান চাপলেই সঙ্গে সঙ্গে কেনা হবে।
> - প্রতি বছরের নবায়ন হবে ওয়ালেট থেকে, স্বয়ংক্রিয়ভাবে।
>
> আপনি `owner\approve-D281.ps1` চালিয়ে `Change-Request: D281` দিয়ে commit করলে তবেই এটি অনুমোদিত হবে।

## অনুমোদনের আগে জেনে নিন (সৎ সীমা)
- **Cloudflare-এর Registrar API এখনো beta।** নথি অনুযায়ী এতে ডোমেইন খোঁজা, খালি কিনা দেখা আর কেনা যায়। কিন্তু API দিয়ে ৪০টির মতো extension কেনা যায়, যেখানে ড্যাশবোর্ডে যায় ৪০০-র বেশি। .com, .org, .net থাকার কথা, তবে তালিকাটি API নিজেই জানায়। সূত্র: https://developers.cloudflare.com/registrar/registrar-api/ ও https://blog.cloudflare.com/registrar-api-beta/
- **Cloudflare-এর reseller ব্যবস্থা এখনো চালু হয়নি।** তাই কেনা প্রতিটি ডোমেইন থাকবে **আপনার** Cloudflare অ্যাকাউন্টে, আর টাকা কাটবে আপনার অ্যাকাউন্টের কার্ড থেকে। প্রতিষ্ঠান ওয়ালেট থেকে টাকা দেবে আপনাকে। অন্যের জন্য ডোমেইন কিনে দেওয়া Cloudflare-এর নিয়মে চলে কিনা, এজেন্ট নিশ্চিত হতে পারেনি। আপনি Cloudflare-এর Domain Registration Agreement পড়ে নিশ্চিত হয়ে নিন।
- **নিবন্ধিত মালিকের নাম:** এই খসড়ায় Cloudflare-এর নিয়মমতো আপনার অ্যাকাউন্টের default contact বসবে, আর WHOIS privacy চালু থাকবে। প্রতিষ্ঠান চলে যেতে চাইলে ডোমেইন হস্তান্তর আপনি হাতে করবেন। প্রতিষ্ঠানের নিজের নামে নিবন্ধন চাইলে, অনুমোদনের আগে এজেন্টকে বলুন।
- **সার্ভারের token-এ বাড়তি অনুমতি লাগবে:** D270-এর token-এ শুধু SSL ও Zone-Read অনুমতি আছে। এর সাথে Registrar-Write, আর কেনা ডোমেইনের DNS-এ রেকর্ড বসানোর অনুমতি দিতে হবে। token আপনি নিজে বানিয়ে সার্ভারে রাখবেন; এজেন্ট তা কখনো দেখবে না।
- কেনা ডোমেইনটি সাইটের সাথে ঠিক কীভাবে জুড়বে, তা প্রথম একটি আসল ডোমেইনে আপনি পরীক্ষা করে নিশ্চিত করবেন। নিজের অ্যাকাউন্টের zone হলে custom hostname আর CNAME মিলিয়ে চালু হওয়ার কথা।

## কী হবে
- **দুটি পথই থাকবে (মালিকের কথা):**
  - **এখান থেকে কেনা:** DNS নিজে থেকেই বসে যায়, প্রতিষ্ঠানকে কিছু করতে হয় না। .bd ছাড়া, Cloudflare যেগুলো বিক্রি করে সেগুলোর জন্য।
  - **বাইরে থেকে কিনে যোগ করা:** যেকোনো ডোমেইন, .bd সহ। যোগ করার পর প্রতিষ্ঠান নিজে তার DNS প্যানেলে CNAME বসায় (D270-এর এখনকার পথ)।
  - পাতায় দুটি পাশাপাশি থাকে, আর সহজ ভাষায় লেখা থাকে: "এখান থেকে কিনলে সেটআপ স্বয়ংক্রিয়; বাইরে থেকে কিনলে নিজে সেটআপ করতে হবে।"
- **কোথায়:** `/admin/settings/domain` পাতায় "নতুন ডোমেইন কিনুন" অংশ। এটি দেখাবে শুধু তখন, যখন `custom_domain` চালু আর কেনা চালু আছে। .bd ডোমেইন আগের মতোই বাইরে থেকে কিনে "নিজের ডোমেইন যোগ করুন" দিয়ে আনতে হবে।
- **খোঁজা:** প্রতিষ্ঠান নাম লেখে। সার্ভার Cloudflare থেকে খালি কিনা আর দাম আনে, তারপর টাকায় দেখায়: `ceil(USD দাম × ডলারের রেট) + ফি`।
  - ডলারের রেট আর ফি Super Admin ঠিক করবেন (platform setting `domain_purchase`: `enabled`, `usd_rate`, `fee`)।
  - কেনা বন্ধ বা রেট বসানো না থাকলে কিছু বিক্রি হবে না।
  - শুধু এক বছরের নিবন্ধন।
- **কেনা:** নিশ্চিত করার বার্তার পর, একটি লেনদেনে:
  1. ওয়ালেট থেকে টাকা কাটা হয় (নতুন ধরন `domain`)।
  2. তারপর Cloudflare-এ কেনা হয়।
  3. সফল হলে ডোমেইনটি নিজে থেকেই `institution_domains`-এ যোগ হয় আর DNS রেকর্ড বসে।
  4. Cloudflare ব্যর্থ হলে, বা "action_required" আসলে, পুরো টাকা ওয়ালেটে ফেরত যায় (ধরন `refund`)। টাকার কোনো সারি মোছা হয় না (D32)।
  - ওয়ালেটে টাকা কম থাকলে কেনা হয় না, আর ওয়ালেট পাতার লিংক দেখায়।
- **নবায়ন (আপনার কার্ড বাঁচাতে):** Cloudflare নিজের নিয়মে মেয়াদ শেষের প্রায় ৩০ দিন আগে কার্ড থেকে টাকা কাটে, তবে শুধু তখন, যখন auto-renew চালু থাকে। সূত্র: https://developers.cloudflare.com/registrar/account-options/renew-domains/ তাই:
  - কেনার সময়েই Cloudflare-এ auto-renew **বন্ধ** রাখা হয়।
  - মেয়াদ শেষের ৬০ দিন আগে অ্যাডমিনকে জানানো হয়।
  - ৪৫ দিন আগে তখনকার রেট ও ফি-তে ওয়ালেট থেকে টাকা কাটা হয়। টাকা কাটা সফল হলে তবেই auto-renew চালু করা হয়। Cloudflare নবায়ন করলে auto-renew আবার বন্ধ হয়।
  - ওয়ালেটে টাকা না থাকলে ৩৫ দিন আগে পর্যন্ত প্রতিদিন আবার চেষ্টা হয়। তখনো না হলে auto-renew বন্ধই থাকে, তাই Cloudflare আপনার কার্ড থেকে কিছু কাটে না। অ্যাডমিনকে জানানো হয়, আর মেয়াদ শেষে ডোমেইন বন্ধ (`disabled`) হয়।
  - Cloudflare নবায়ন না করলে (কার্ড ব্যর্থ ইত্যাদি) মেয়াদ শেষে ওয়ালেটের টাকা ফেরত যায় (`refund`)।
  - প্রতিদিন একবার Cloudflare থেকে প্রতিটি ডোমেইনের auto-renew আর মেয়াদ মিলিয়ে দেখা হয়। কোনো ডোমেইনে টাকা না নিয়েই auto-renew চালু পাওয়া গেলে সেটি বন্ধ করা হয়, আর Super Admin-কে জানানো হয়।
  - নিজের ঠিকানা (subdomain) সবসময় কাজ করে।
- **সরানো:** প্রতিষ্ঠান কেনা ডোমেইন সরালে শুধু সাইট থেকে খোলে; ডোমেইনটি আপনার অ্যাকাউন্টে থেকে যায়, আর তার নবায়ন বন্ধ হয়। টাকা ফেরত হয় না।
- **Super Admin:** কেনা ডোমেইনগুলোর তালিকা দেখবেন: প্রতিষ্ঠান, ডোমেইন, মেয়াদ, নবায়নের অবস্থা আর নেওয়া টাকা।
- **নতুন টেবিল `domain_purchases`:**
  - প্রতিষ্ঠান, ডোমেইন, USD দাম, রেট, ফি, টাকার অঙ্ক, অবস্থা (`pending`, `registered`, `failed`, `refunded`, `expired`), মেয়াদ, auto-renew, ledger সারি আর কে কিনেছে।
  - `sms_credit_transactions.type`-এ নতুন মান `domain`।
  - টাকা `DECIMAL`-এ থাকবে, `float` নয়।
- **পরীক্ষা ও নিরাপত্তা:**
  - পরীক্ষায় আসল Cloudflare নয়, একটি নকল (fake) ব্যবহার হবে (G17)।
  - লগে ডোমেইনের মালিক, ফোন বা টাকার অঙ্ক থাকবে না।
  - token শুধু সার্ভারে থাকবে।
- **কাজ:** CDM.3 (backend: খোঁজা, কেনা, ফেরত, নবায়ন, Super Admin সেটিং ও তালিকা), CDM.4 (ডোমেইন পাতায় কেনার অংশ)।

## সারি

| D281 | Institutions buy a new (non-.bd) domain from the Domain page through Cloudflare Registrar, paid from the wallet (owner, 2026-12-11; extends D270) | Owner approved (2026-12-11). Owner (chat): every extension except .bd is bought from /admin/settings/domain, from Cloudflare; paid from the institution wallet (D218); price = Cloudflare's price plus the owner's fee; no Super Admin approval, bought at once; renewed every year from the wallet. (1) Both ways stay, side by side on the page with a plain note: buying here sets the domain up automatically; any domain (.bd included) bought elsewhere is still added as in D270 and its DNS set by the institution. Buying here covers only extensions the Cloudflare Registrar API offers (beta; it reports its own list), never .bd. Domains are registered in the platform's own Cloudflare account with its default registrant contact and WHOIS privacy; the owner handles any transfer out by hand. The server token gains Registrar write and DNS edit for the bought domains (owner-held, agents never see, request, log or commit it). (2) Shown only when `custom_domain` is on (D47, no plan check) and platform setting `domain_purchase` (`enabled`, `usd_rate`, `fee`, set by the Super Admin) is enabled with a rate. Price in taka = `ceil(usd_price × usd_rate) + fee`; one-year registrations only. (3) Buying: after a confirm, the wallet is debited (new `sms_credit_transactions.type` value `domain`), then Cloudflare registers; on success an `institution_domains` row is created and its DNS set so it becomes active by the D270 path; if Cloudflare fails or answers action_required the whole amount is credited back (`refund`); no money row is ever deleted (D32); an empty wallet refuses with a link to the wallet page. (4) Renewal, so the owner's card is never charged for an unpaid renewal (Cloudflare charges auto-renew about 30 days before expiry, only while auto-renew is on): every domain is registered with auto-renew off; notice 60 days before expiry; 45 days before, the wallet is debited at the then-current rate and fee, and only after that debit is auto-renew switched on (and off again once Cloudflare has renewed); an unpaid wallet is retried daily until 35 days before, then auto-renew stays off, the admin is told, and at expiry the domain row becomes `disabled`; if Cloudflare does not renew a paid domain, the amount is credited back at expiry (`refund`). A daily check reads each domain's auto-renew and expiry from Cloudflare and switches off any auto-renew found on without a wallet payment, telling the Super Admin. The default subdomain always works. Removing a bought domain only stops it serving and its renewal; no refund. (5) New table `domain_purchases` (institution, domain, usd_price, usd_rate, fee, amount DECIMAL(10,2), status pending/registered/failed/refunded/expired, expires_at, auto_renew, ledger row, created_by), written into `docs/database/schema.sql` and the migration inventory; the Super Admin sees a list of all purchases. Tests use a fake registrar, never the real API (G17); no owner, phone or amount in logs. (6) Tasks: CDM.3 backend (search, buy, refund, renew, Super Admin setting and list), CDM.4 the buying part of the Domain page. Allowed under `Change-Request: D281`: `docs/modules/custom-domain.md` (a new section), `docs/API.md`, `docs/API-ERRORS.md`, `docs/database/schema.sql`, the migration inventory, `docs/ops/custom-domain-cloudflare-saas.md` and the task plan. Everything else in D270 stands. |
