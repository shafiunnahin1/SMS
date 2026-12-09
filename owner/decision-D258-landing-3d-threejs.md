# খসড়া সিদ্ধান্ত D258 — SN-LMS ল্যান্ডিং পেজে Three.js দিয়ে 3D hero

> এজেন্টের খসড়া (2026-12-09)। `owner/approve-D258.ps1` মালিক চালাবেন (এজেন্ট নয়): শুধু `docs/LOCKED-DECISIONS.md`-এ সারি যোগ; এক commit; পুশ নয়। এরপর এজেন্ট package যোগ ও কাজ করবে `Change-Request: D258` দিয়ে।

## কেন
মালিক চান central ল্যান্ডিং পেজ (D251) 3D animated হোক, আসল 3D (Three.js) দিয়ে (2026-12-09, চ্যাটে "খ")। G7 অনুযায়ী নতুন package-এর জন্য লিখিত সিদ্ধান্ত লাগে।

## প্রস্তাবিত সারি
| D258 | SN-LMS landing page 3D hero with Three.js (owner, 2026-12-09) | Owner approved (2026-12-09). The frontend may add exactly one runtime package, `three` pinned to `0.187.0` (no other package, no version range). It is used only by the central landing page (D251) hero: an animated 3D scene loaded with a dynamic `import()` so no other page or tenant bundle loads it. It renders nothing 3D (a static hero stays) when the visitor prefers reduced motion, WebGL is unavailable, or the screen is under 360px wide; it pauses when the tab is hidden or the scene is off screen. No colours outside theme tokens, no text inside the 3D scene (all text stays `t()` in bn/en), no network asset from a third-party host. The rest of D251 is unchanged. |
