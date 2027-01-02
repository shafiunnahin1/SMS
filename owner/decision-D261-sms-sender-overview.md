# খসড়া সিদ্ধান্ত D261 — SAP.1: SMS Sender ID পাতা শুধু দেখার জন্য (অনুমোদন নয়)

> এজেন্টের খসড়া (2026-12-09)। `owner/approve-D261.ps1` মালিক চালাবেন (এজেন্ট নয়): শুধু `docs/LOCKED-DECISIONS.md`-এ সারি যোগ; এক commit; পুশ নয়। এরপর SAP.1-এর commit-এ `Change-Request: D260` ও `Change-Request: D261`।

## কেন
D260 SAP.1 পুরনো spec-এর (notifications.md Revision 6.2) অনুমোদন-সারি বানাতে বলে; কিন্তু D59-এ প্রতিষ্ঠান নিজের BulkSMSBD account, নিজের key ও sender দিয়ে পাঠায়, কোনো অনুমোদন লাগে না (docs/BLOCKED.md, 2026-12-09)। মালিক তিন পথের মধ্যে (খ) বেছেছেন (2026-12-09, চ্যাটে): শুধু দেখার পাতা।

## প্রস্তাবিত সারি
| D261 | SAP.1 is a read-only overview of institutions' own SMS routes; no sender approval (owner, 2026-12-09) | Owner approved (2026-12-09). Refines D260 SAP.1 and keeps D59 unchanged: there is NO approve/reject and `sms_sender_status` stays unused. `/super-admin/sms-senders` ("SMS Sender ID") lists every institution with: name, own sender ID, own route on/off, universal route on/off, whether an own API key is stored (yes/no only, never the key or any part of it), and the last change time; filter by "own route on". Served by `GET /super/sms-senders` (role super_admin, cursor pagination, per_page ≤ 100) on the existing Super Admin SMS controller; read-only, no new table or column. The approve/reject endpoints of notifications.md Revision 6.2 are not built. |
