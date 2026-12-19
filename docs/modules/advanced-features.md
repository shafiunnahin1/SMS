# Advanced Features — Revision 5

---

## 1. AI-Powered Features (Claude/ChatGPT Integration)

### Overview
SaaS platform-এ AI assistant যোগ করা। Admin প্রশ্ন করলে AI উত্তর দেবে।

### Use Cases
```
1. "Class 10-এর গত মাসের উপস্থিতি কেমন ছিল?" → AI pulls data + natural language answer
2. "কোন ছাত্রের ফি সবচেয়ে বেশি বকেয়া?" → AI aggregates + ranks
3. "এই মাসে কোন বিষয়ে পাসের হার কম?" → AI analyzes results
4. Notice লেখতে সাহায্য → AI drafts notice from bullet points
5. Homework question generate → AI creates MCQ from topic
```

### AiAssistantService.php
```php
class AiAssistantService
{
    public function chat(string $prompt, array $institutionContext): string
    {
        // Inject institution data into context
        $systemPrompt = "You are a helpful institution management assistant for {$institutionContext['name']}. 
            Total students: {$institutionContext['total_students']}. 
            Answer questions about this institution only. Be concise and helpful.";

        $response = Http::withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model'      => 'claude-haiku-4-5-20251001',
            'max_tokens' => 500,
            'system'     => $systemPrompt,
            'messages'   => [['role' => 'user', 'content' => $prompt]],
        ]);

        return $response->json('content.0.text');
    }

    public function generateNotice(string $topic, string $audience): string
    {
        return $this->chat(
            "Write a formal institution notice about: {$topic}. Target: {$audience}. 
             Include: date, subject, body, signature line. Format: plain text.",
            app('currentInstitution')->toArray()
        );
    }

    public function generateQuestions(string $topic, string $subject, int $count = 5): array
    {
        $response = $this->chat(
            "Generate {$count} MCQ questions about '{$topic}' for subject '{$subject}'. 
             Format as JSON array: [{question, options:[A,B,C,D], answer, explanation}]",
            []
        );
        return json_decode($response, true) ?? [];
    }
}
```

### API
```
POST /ai/chat              → AI chat (admin/teacher)
POST /ai/generate-notice   → AI-drafted notice
POST /ai/generate-questions → MCQ from topic
GET  /ai/analytics-summary → AI summary of institution performance
```

### React Component
```jsx
// components/AiAssistant.jsx
const [messages, setMessages] = useState([])
const [input, setInput] = useState('')

const chatMutation = useMutation({
  mutationFn: (msg) => api.post('/ai/chat', { message: msg }),
  onSuccess: (res) => {
    setMessages(prev => [...prev,
      { role: 'user', content: input },
      { role: 'assistant', content: res.data.reply }
    ])
    setInput('')
  }
})
```

---

## 2. Student Analytics Dashboard (Performance Insights)

### Overview
ছাত্রের performance trend, attendance pattern, subject-wise weakness analysis।

### Analytics Data Points
```php
// GET /students/{id}/analytics
public function getStudentAnalytics(int $studentId): array
{
    $student = Student::findOrFail($studentId);

    // 6-month result trend
    $resultTrend = Result::where('student_id', $studentId)
        ->with(['exam', 'subject'])
        ->latest()
        ->take(50)
        ->get()
        ->groupBy('exam.name')
        ->map(fn($r) => [
            'exam' => $r->first()->exam->name,
            'gpa'  => round($r->avg('grade_point'), 2),
            'avg'  => round($r->avg('marks_obtained'), 2),
        ]);

    // Subject-wise performance
    $subjectPerf = Result::where('student_id', $studentId)
        ->with('subject')
        ->get()
        ->groupBy('subject.name')
        ->map(fn($r) => [
            'subject'  => $r->first()->subject->name,
            'avg'      => round($r->avg('marks_obtained'), 2),
            'highest'  => $r->max('marks_obtained'),
            'lowest'   => $r->min('marks_obtained'),
            'trend'    => $r->avg('marks_obtained') > 60 ? 'good' : 'needs_improvement',
        ]);

    // Monthly attendance trend
    $attendanceTrend = Attendance::where('student_id', $studentId)
        ->selectRaw('DATE_FORMAT(date, "%Y-%m") as month, 
                     SUM(status="present") as present,
                     COUNT(*) as total')
        ->groupBy('month')
        ->orderBy('month')
        ->take(6)
        ->get()
        ->map(fn($r) => [
            'month'      => $r->month,
            'percentage' => $r->total > 0 ? round(($r->present / $r->total) * 100, 1) : 0,
        ]);

    // Class rank over time
    $classRanks = ReportCardSummary::where('student_id', $studentId)
        ->with('exam')
        ->get()
        ->map(fn($r) => [
            'exam'     => $r->exam->name,
            'position' => $r->class_position,
            'gpa'      => $r->gpa,
        ]);

    return compact('resultTrend', 'subjectPerf', 'attendanceTrend', 'classRanks');
}
```

### React Analytics Page
```jsx
// pages/admin/students/StudentAnalytics.jsx
// Using recharts:
// 1. GPA trend line chart (exam-wise)
// 2. Subject performance radar chart
// 3. Monthly attendance bar chart
// 4. Class rank progression line
// 5. Subject weakness highlight (red if avg < 40)
```

---

## 3. School Bus Live Tracking (GPS) — Revision RM-1 (D268 (8))

> **বদল:** আগের নকশার GPS-tracker hardware, SIM ও API-key endpoint (`POST /vehicles/{id}/location`) **বাতিল** (D268 (8))। নতুন যন্ত্র লাগে না: **ড্রাইভারের ফোনই মূল উৎস**, যাত্রীর ফোন শুধু ওঠা-নামা নিশ্চিত করা ও ব্যাকআপ। অ্যাপের কাঠামো, সিঙ্ক ও নিরাপত্তা: `docs/modules/mobile-app.md`। ভিত্তি-ডেটা (বাস, রুট, স্টপ, কোন ছাত্র কোন রুটে): `docs/modules/transport.md`। সম্মতি: `docs/legal/privacy-and-consent.md`।
> **গেট:** `transport` মডিউল চালু থাকলে প্রতিষ্ঠান-সেটিং "বাস-লোকেশন" চালু করা যায় (ডিফল্ট বন্ধ)। D47 অনুযায়ী কোনো plan-সীমা বা আকার-ভিত্তিক গেট নয়।

### 3.1 কে কী করে
| ভূমিকা | কী পারে | কী পারে না |
|---|---|---|
| `driver` (নতুন, D268 (8)) | নিজের বাসের যাত্রা শুরু/শেষ; যাত্রার সময় লোকেশন পাঠানো; নিজের রুটের যাত্রী-তালিকায় ওঠা/নামা চিহ্ন | অন্য বাস/রুট দেখা; ছাত্রের অন্য তথ্য (ফল, ফি, ঠিকানা) দেখা; যাত্রার বাইরে লোকেশন পাঠানো |
| যাত্রী (ছাত্র নিজে, বা সঙ্গে থাকা অভিভাবক) | QR স্ক্যান বা এক ট্যাপে "উঠেছি"/"নেমেছি"; চেক-ইন থাকা অবস্থায় বাসের লোকেশনের ব্যাকআপ (সম্মতিসহ) | চেক-ইনের বাইরে বা যাত্রা শেষে কোনো লোকেশন পাঠানো |
| `parent` | শুধু নিজের সন্তানের বাস, শুধু চলমান যাত্রায়: অবস্থান, পরের স্টপ, সন্তান উঠেছে/নেমেছে কি না | অন্য বাস; পুরনো যাত্রার পথ (ইতিহাস) |
| admin | সব বাসের চলমান অবস্থান; সংরক্ষণ-সীমার ভেতরে যাত্রার ইতিহাস; ড্রাইভার ও বাস জোড়া; ওঠা-নামার দ্বন্দ্ব নিষ্পত্তি | সংরক্ষণ-সীমার পরের লোকেশন (মুছে যায়) |

- `driver` একটি institution-ভূমিকা; একজন ড্রাইভার একটি user, যার সাথে এক বা একাধিক বাস জোড়া (`vehicles.driver_user_id`)। বিদ্যমান `vehicles.driver_name/driver_phone` প্রদর্শনের জন্য থাকে; যার ফোন নেই তার জন্য শুধু সেগুলোই।
- হেল্পার আলাদা ভূমিকা নয়; প্রয়োজনে admin তাকেও `driver` ভূমিকা দিয়ে একই বাসে জোড়া দিতে পারেন (একটি যাত্রায় লোকেশন যায় শুধু যিনি যাত্রা শুরু করেছেন তাঁর ফোন থেকে)।

### 3.2 যাত্রা (trip)
1. **শুরু:** ড্রাইভার অ্যাপে বাস, রুট ও দিক (`pickup` সকাল / `drop` বিকেল) বেছে "যাত্রা শুরু" চাপেন। নেট না থাকলেও শুরু হয় — অফলাইন অপারেশন `transport.trip` (`action=start`, নিজস্ব `client_uuid`)।
2. **চলাকালীন:** ফোনে **foreground service** চলে, স্থায়ী বিজ্ঞপ্তি "যাত্রা চলছে — লোকেশন পাঠানো হচ্ছে" দেখায়। লোকেশন নেওয়ার ব্যবধান config-এ (সময় ও দূরত্ব দুটোই, যেটা আগে)। নেট না থাকলে বিন্দুগুলো ফোনের এনক্রিপ্টেড ডাটাবেসে জমে, পরে একসাথে যায়।
3. **শেষ:** ড্রাইভার "যাত্রা শেষ" চাপেন (`transport.trip`, `action=end`)। ভুলে গেলে নিরাপত্তা-জাল:
   - রুটের শেষ স্টপে পৌঁছানোর পর ঠিক-করা মিনিট (config) চলাচল না থাকলে অ্যাপ নিজেই শেষ করার প্রস্তাব দেয়;
   - সর্বোচ্চ যাত্রা-দৈর্ঘ্য (config) পেরোলে ফোন লোকেশন নেওয়া বন্ধ করে, সার্ভার যাত্রা `auto_ended` চিহ্নিত করে।
4. একটি বাসে একসাথে একটিই চলমান যাত্রা। দুটি ফোন একই বাসে যাত্রা শুরু করলে প্রথমটি সার্ভারে যেটি আগে পৌঁছায় সেটি থাকে; অন্যটি `needs_review` (মানুষ দেখবে, D268 (4)) — তার বিন্দু চলমান দেখায় যায় না।
5. **যাত্রার বাইরে কখনো লোকেশন নয়:** সার্ভার যাত্রার শুরু-শেষ সময়ের বাইরের বা শেষ হওয়া যাত্রার বিন্দু গ্রহণ করে না (`rejected`, কারণ `trip_not_active`)। ড্রাইভারের ব্যক্তিগত চলাচল কখনো রেকর্ড হয় না।

### 3.3 লোকেশন-বিন্দু
- অপারেশন `transport.location`: একসাথে অনেক বিন্দু (সীমা config-এ); প্রতিটিতে যাত্রার `client_uuid`, অক্ষাংশ, দ্রাঘিমাংশ, নির্ভুলতা (মিটার), গতি, দিক, ফোনের সময়, উৎস (`driver` / `passenger`)।
- সার্ভার নিজে যাচাই করে (G9 "ক্লায়েন্ট বিশ্বাস নয়"): যাত্রা চলমান কি না; পাঠানো user সেই যাত্রার ড্রাইভার বা চেক-ইন থাকা যাত্রী কি না; অসম্ভব লাফ (গতি config-সীমার বেশি) বা অতিরিক্ত অনির্ভুল বিন্দু **মোছা হয় না, সন্দেহ-চিহ্নিত** হয় ও চলমান দেখায় বাদ পড়ে; ফোনের সময় সার্ভার-সময় থেকে বেশি দূরে হলে চিহ্ন।
- চলমান দেখায় একটি বাসের "এখনকার অবস্থান" = সেই যাত্রার সবচেয়ে নতুন বৈধ বিন্দু; বিন্দু কত পুরনো তা পাশে লেখা ("২ মিনিট আগে")। ঠিক-করা মিনিট (config) নতুন বিন্দু না এলে "সংকেত নেই" দেখায় — অবস্থান অনুমান করে দেখানো হয় না।
- লগে কোনো স্থানাঙ্ক, ছাত্রের নাম বা ফোন নম্বর নয় (G9, D268 (5))।

### 3.4 যাত্রীর ফোন: ওঠা-নামা ও ব্যাকআপ
1. **ওঠা/নামা নিশ্চিত করা** — অপারেশন `transport.boarding` (`board` / `leave`), তিন উপায়ের যেকোনোটি:
   - বাসে লাগানো QR (প্রতি বাসের স্থায়ী কোড; শুধু বাস চেনায়, চলমান যাত্রা সার্ভার নিজে খুঁজে নেয়) যাত্রীর ফোনে স্ক্যান;
   - যাত্রীর অ্যাপে চলমান যাত্রা দেখা গেলে এক ট্যাপ;
   - যার ফোন নেই: ড্রাইভারের অ্যাপে নিজের রুটের যাত্রী-তালিকায় (শুধু নাম ও স্টপ) ট্যাপ।
2. সার্ভার মেলায়: ছাত্রটি `student_transport`-এ সেই রুটে সেদিন চালু আছে কি না (`started_on`/`ended_on`), দিক মেলে কি না। না মিললে `needs_review` (যেমন অন্য রুটের বাসে উঠেছে) — admin দেখেন।
3. একই ছাত্রের জন্য যাত্রী-ফোন ও ড্রাইভার-তালিকা দুটোই এলে সময়ের আগেরটি থাকে, অন্যটি `duplicate`; ভিন্ন হলে (একটি বলে উঠেছে, অন্যটি বলে ওঠেনি) `needs_review`।
4. **ব্যাকআপ উৎস:** শুধু যখন যাত্রী চেক-ইন আছে **এবং** ড্রাইভারের ফোন থেকে ঠিক-করা মিনিট (config) কোনো বিন্দু আসেনি — তখন যাত্রীর ফোন বাসের লোকেশন পাঠায় (`source=passenger`)। এটি **বাসের** অবস্থান হিসেবে রাখা হয়, ছাত্রের পথ হিসেবে নয়; ড্রাইভারের বিন্দু আবার এলে যাত্রী-ফোন থামে। একই যাত্রায় একাধিক যাত্রী-ফোন সক্রিয় হলে সার্ভার একটিকেই বেছে নেয় (সবচেয়ে নির্ভুল সাম্প্রতিক)।
5. **ছাত্রকে কখনো একটানা অনুসরণ নয়:** "নেমেছি", যাত্রা শেষ বা চেক-ইনের পর সর্বোচ্চ সময় (config) পেরোলে যাত্রী-ফোন লোকেশন নেওয়া বন্ধ করে। চেক-ইন না থাকলে যাত্রী-ফোন কোনোদিন লোকেশন নেয় না।
6. অভিভাবককে "উঠেছে / নেমেছে" push (D268 (7)) — প্রতিষ্ঠান-সেটিং; চালু থাকলে, আর অভিভাবক অ্যাপে বন্ধ করতে পারেন।

### 3.5 সম্মতি (D268 (5), (8))
- **যাত্রীর ফোনে লোকেশন:** `consents.type = location`, অভিভাবকের দেওয়া (১৮+ ছাত্রের ক্ষেত্রে সে নিজে, `privacy-and-consent.md`-এর নিয়মে)। না থাকলে যাত্রী-ফোন শুধু QR/ট্যাপে ওঠা-নামা জানায়, লোকেশন কখনো নয়। প্রত্যাহার করলে পরের সিঙ্কে ফোন থামে, সার্ভারও আর গ্রহণ করে না।
- **অভিভাবকের বাস দেখা** সম্মতি-নির্ভর নয় (এটি সেবা), কিন্তু শুধু নিজের সন্তানের রুটের বাস, শুধু চলমান যাত্রায়।
- **ড্রাইভারের সম্মতি:** প্রথম যাত্রার আগে একবার "যাত্রা চলাকালীন এই ফোনের লোকেশন প্রতিষ্ঠানে যাবে" স্বীকৃতি (user-এর নিজের সম্মতি, `audit_logs`-এ); Android-এর লোকেশন-অনুমতি ফোনে আলাদাভাবে চাওয়া হয় (`mobile-app.md` §১১)।
- অনুমতি না দিলে বা ফোনের লোকেশন বন্ধ থাকলে যাত্রা শুরু হয় না — অ্যাপ কারণ দেখায়; লুকিয়ে বা জোর করে লোকেশন নেওয়া হয় না।

### 3.6 সংরক্ষণ (retention)
- লোকেশন-বিন্দু ও যাত্রী-ফোনের ব্যাকআপ-বিন্দু: ৩০ দিন (D273; `transport.location_retention_days`, config, শুরুর মান 30) পেরোলে প্রতিদিনের কাজে **স্থায়ীভাবে মুছে** যায় (সব-tenant কাজ `Tenancy::each`, D25)।
- ওঠা-নামার রেকর্ড: একই সীমায় মোছা (এটিও শিশুর চলাচলের তথ্য) — আলাদা মেয়াদ লাগবে কি না মালিকের খোলা সিদ্ধান্ত (§3.11)।
- যাত্রার সারাংশ (বাস, রুট, দিক, ড্রাইভার, শুরু-শেষ সময়, অবস্থা) স্থানাঙ্ক ছাড়া থাকে।
- ছাত্র মুছে ফেলা/বেনামিকরণ (`StudentErasureService`) হলে তার ওঠা-নামার রেকর্ডও মোছা হয়।

### 3.7 টেবিল (নাম ও উদ্দেশ্য; কলাম `docs/database/schema.sql`-এ, আলাদা spec-commit-এ)
| টেবিল / কলাম | উদ্দেশ্য |
|---|---|
| `vehicles.driver_user_id` (নতুন কলাম, NULL) | বাসের সাথে ড্রাইভার-user জোড়া |
| `transport_trips` (নতুন) | একটি যাত্রা: বাস, রুট, দিক, ড্রাইভার, `client_uuid`, শুরু/শেষ (ফোন ও সার্ভার সময়), অবস্থা `active/ended/auto_ended/needs_review` |
| `vehicle_locations` (বদলানো নকশা; এখনো তৈরি হয়নি, তাই migration-বদল নয়) | যাত্রার বিন্দু: `trip_id`, উৎস `driver/passenger`, পাঠানো user, নির্ভুলতা, গতি, দিক, ফোনের সময়, পৌঁছানোর সময়, সন্দেহ-চিহ্ন |
| `transport_boardings` (নতুন) | যাত্রায় ছাত্রের ওঠা/নামা: `board/leave`, উপায় `qr/tap/driver_list`, `client_uuid`, কে চিহ্ন দিল, সময় |
| `consents.type` নতুন মান `location` | যাত্রী-ফোনে লোকেশনের সম্মতি |

সব নতুন টেবিল `BelongsToInstitution` (D25); `UNIQUE (institution_id, client_uuid)` যেখানে অপারেশন থেকে সারি আসে।

### 3.8 API (`/api/mobile/v1`; সিঙ্ক-খাম `mobile-app.md` §৫)
```
POST /sync/operations                 → transport.trip / transport.location / transport.boarding (অফলাইন সারি)
GET  /transport/my-vehicles           → driver: নিজের বাস, রুট, স্টপ, যাত্রী-তালিকা (নাম ও স্টপ মাত্র)
GET  /transport/live?student_id=      → parent: নিজের সন্তানের চলমান যাত্রা (অবস্থান, বয়স, পরের স্টপ, ওঠা/নামা)
GET  /transport/live                  → admin: সব চলমান যাত্রা
GET  /transport/trips/{id}/track      → admin (web ও অ্যাপ): সংরক্ষণ-সীমার ভেতরের পথ
GET  /transport/vehicles/{id}/qr      → admin: বাসে লাগানোর স্থির QR (শুধু বাস চেনায়, §3.4)
```
- `live` অ্যাপে poll করা হয় (ব্যবধান config-এ, শুধু পর্দা খোলা থাকলে); real-time চ্যানেল পরের সংস্করণ।
- নিজের নয় এমন ছাত্র/বাস চাইলে `403`; চলমান যাত্রা না থাকলে `200` খালি উত্তর ("এখন কোনো যাত্রা নেই")।
- error-কোড (`trip_not_active`, `trip_conflict`, `not_on_route`) এখন শুধু এখানে; `docs/API.md` / `docs/API-ERRORS.md`-এ তোলা মালিকের অনুমোদনসাপেক্ষ (`docs/DECISIONS.md`)।

### 3.9 মানচিত্র ও ETA
- অ্যাপ ও web-এ মানচিত্রে বাসের চিহ্ন, রুটের স্টপ, পরের স্টপ। মানচিত্র-সেবা (Google Maps / OpenStreetMap-ভিত্তিক) ও তার key মালিকের সিদ্ধান্ত; package G7-অনুমোদনসাপেক্ষ। key কখনো repository-তে নয় (D268 (11))।
- ETA প্রথম সংস্করণে সরল: স্টপের ক্রম (`route_stops.sequence`) ও নির্ধারিত সময় (`pickup_time`/`drop_time`) থেকে "পরের স্টপ" ও "আনুমানিক দেরি"; রাস্তার-ট্রাফিক-ভিত্তিক ETA নয়।

### 3.10 গ্রহণ-পরীক্ষা (সারাংশ; RM প্ল্যানে টাস্ক-অনুযায়ী)
- যাত্রা শুরু হয়নি বা শেষ হয়েছে → লোকেশন `rejected trip_not_active`, সংরক্ষিত হয় না।
- অফলাইনে শুরু-চলা-শেষ → নেট এলে একবারই সারি তৈরি (`client_uuid`); দুবার পাঠালে `duplicate`।
- একই বাসে দুই ড্রাইভার একসাথে → দ্বিতীয়টি `needs_review`, চলমান দেখায় একটিই।
- অভিভাবক অন্য ছাত্রের `student_id` দিলে `403`; অন্য প্রতিষ্ঠানের বাস কখনো দেখা যায় না (D25)।
- `location` সম্মতি নেই → যাত্রী-ফোনের লোকেশন `rejected`; QR-ওঠা গৃহীত।
- যাত্রী "নেমেছি"-র পরে যাত্রী-ফোনের বিন্দু `rejected`।
- ড্রাইভারের বিন্দু আসছে → যাত্রী-ফোনের ব্যাকআপ গ্রহণ হয় না; থেমে গেলে (config-মিনিট) গৃহীত।
- অসম্ভব লাফ → সন্দেহ-চিহ্নিত, মোছা নয়, চলমান দেখায় বাদ।
- সংরক্ষণ-সীমা পেরোনো বিন্দু ও ওঠা-নামা মুছে যায়; যাত্রা-সারাংশ থাকে।
- লগে স্থানাঙ্ক/নাম/ফোন নেই।

### 3.11 মালিকের খোলা সিদ্ধান্ত
- ~~লোকেশনের সংরক্ষণ-দিন~~ (D273: ৩০ দিন); ওঠা-নামার আলাদা মেয়াদ লাগবে কি না।
- লোকেশন-ব্যবধান, "সংকেত নেই"-র মিনিট, সর্বোচ্চ যাত্রা-দৈর্ঘ্য, ব্যাকআপ শুরুর মিনিট।
- মানচিত্র-সেবা ও তার খরচ/key।
- "উঠেছে/নেমেছে" push-এর ডিফল্ট (চালু/বন্ধ)।
- `consents.type = location`-এর আইনি ভাষা (আইনজীবী যাচাই)।

---

## 4. Progressive Web App (PWA) Support

### Overview
React app-কে PWA করা — parent/student mobile-এ install করতে পারবে।

### vite.config.js
```javascript
import { VitePWA } from 'vite-plugin-pwa'

export default defineConfig({
  plugins: [
    react(),
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.ico', 'logo.png'],
      manifest: {
        name: 'Education Management',
        short_name: 'SchoolApp',
        // theme_color / name / icons are NOT set here: each institution has its own manifest, served by GET /api/v1/manifest.webmanifest
        // (docs/THEMING.md); index.html links to that URL.
        icons: [
          { src: 'pwa-192.png', sizes: '192x192', type: 'image/png' },
          { src: 'pwa-512.png', sizes: '512x512', type: 'image/png' },
        ],
      },
      workbox: {
        // Offline: cache API responses
        runtimeCaching: [
          {
            urlPattern: /\/api\/v1\/(student\/routine|notices|student\/results)/,
            handler: 'NetworkFirst',
            options: { cacheName: 'api-cache', expiration: { maxAgeSeconds: 3600 } },
          },
        ],
      },
    }),
  ],
})
```

### Offline Features (PWA)
```
Cached for offline:
- Student's class routine
- Recent notices (last 10)
- Last result summary
- Institution contact info

Not available offline:
- Fee payment
- Attendance
- Real-time notifications
```

---

## 5. Dark Mode / Theme Customization — merged into the theme system (Revision 7)
আলাদা করে বানাবেন না। Light/Dark/Auto এখন `institutions.theme_mode` (প্রতিষ্ঠানের default) + ব্যবহারকারীর নিজের পছন্দ (`localStorage['color-mode']`), `theme/ThemeProvider.jsx` ও `tokens.css`-এর `.dark` অংশে (`docs/THEMING.md`)। পুরনো `useTheme.js`/`tailwind.config.js` এখানে আর নেই।

---
## 6. Full Data Export (Institution Backup)

### Overview
Institution admin সব ডেটা একটি ZIP-এ export করতে পারবে।
GDPR compliance + institution data portability।

### What's Exported
```
institution-data-export-2025-01-15.zip
├── students.xlsx          ← সব ছাত্রের তথ্য
├── teachers.xlsx          ← সব শিক্ষকের তথ্য
├── attendance.xlsx        ← সব বছরের attendance
├── results.xlsx           ← সব পরীক্ষার রেজাল্ট
├── fee-payments.xlsx      ← সব ফি পেমেন্ট
├── expenses.xlsx          ← সব খরচের তথ্য
├── notices.json           ← সব নোটিশ
├── classes.json           ← ক্লাস ও সেকশন কনফিগ
└── README.txt             ← How to import guide
```

### ExportController — **সরানো হয়েছে (Revision 15)**
পুরনো `exportAll()` একটি HTTP request-এর ভিতরে সবকিছু zip করত, `storage_path()` ও `Excel::store(..., 'local')`-এ — ভারী (সময়-সীমা), এবং একাধিক সার্ভারে ভাঙে (zip এক সার্ভারে, ডাউনলোড অন্যটিতে)। এর জায়গায় **`docs/modules/platform-ops.md` §৬ (D38)**: queue-job `tenant_exports`, এনক্রিপ্টেড, `private` ডিস্কে (`docs/architecture/file-storage.md`), `temporaryUrl()`-এ ডাউনলোড। কোড এখানে আর নেই; "Full Data Export" মডিউল-কী `analytics`-এর পাশে থাকলেও বাস্তবায়ন সেই job।


### API
```
POST /institution/export/request    → Export শুরু করুন (Queue-এ)
GET  /institution/export/{jobId}    → Export progress চেক
GET  /institution/export/{jobId}/download → Ready হলে download
```

---

## 7. Exam Admit Card Generation

### Overview
প্রতিটি পরীক্ষার আগে ছাত্রদের Admit Card PDF generate করা।

### Database
```sql
ALTER TABLE exams ADD COLUMN admit_card_available TINYINT(1) DEFAULT 0;
ALTER TABLE exams ADD COLUMN admit_card_from DATE;
ALTER TABLE exams ADD COLUMN exam_center VARCHAR(150);
ALTER TABLE exams ADD COLUMN admit_card_instructions TEXT;
```

> **Revision 6.3:** "Subject / Date & Time" সারি আসে `exam_subjects` (`exam_date`, `start_time`, `end_time`, `room`) থেকে — আগে এর কোনো উৎস ছিল না। Admit card তৈরির আগে প্রতিটি `exam_subjects` row-এ তারিখ থাকতে হবে (না থাকলে 422 "পরীক্ষার সময়সূচি সম্পূর্ণ করুন")।

### Admit Card Layout (A5 size)
```
┌─────────────────────────────────────┐
│ [LOGO]  INSTITUTION NAME                 │
│         ADMIT CARD — Annual Exam    │
├─────────────────────────────────────┤
│ Student: Raju Ahmed                 │
│ ID: DHA-2025-001  Roll: 05         │
│ Class: 10A                         │
├──────────────┬──────────────────────┤
│ Subject      │ Date & Time         │
├──────────────┼──────────────────────┤
│ Bengali      │ 01 Mar, 9:00 AM     │
│ English      │ 03 Mar, 9:00 AM     │
│ Math         │ 05 Mar, 9:00 AM     │
├──────────────┴──────────────────────┤
│ Exam Center: Main Building, Room 5  │
│ [QR CODE]                          │
│ Principal Signature                 │
└─────────────────────────────────────┘
```

### API
```
POST /exams/{id}/admit-cards/generate  → Bulk generate all students
GET  /student/exams/{id}/admit-card    → Student's own admit card PDF
GET  /exams/{id}/admit-cards/bulk      → All admit cards (class-wise) PDF
```

---

## 8. Scholarship Management

### Database
```sql
CREATE TABLE scholarships (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    amount DECIMAL(10,2),
    percentage DECIMAL(5,2),
    criteria TEXT,
    funded_by VARCHAR(150),
    academic_year_id BIGINT UNSIGNED,
    total_slots INT,
    available_slots INT,
    application_deadline DATE,
    status ENUM('open','closed','awarded') DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE scholarship_applications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    scholarship_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    reason TEXT,
    documents JSON,     -- uploaded document paths
    gpa DECIMAL(3,2),
    household_income VARCHAR(100),
    status ENUM('pending','approved','rejected') DEFAULT 'pending',
    awarded_amount DECIMAL(10,2) NULL,
    approved_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_application (scholarship_id, student_id),
    FOREIGN KEY (student_id) REFERENCES students(id)
);
```

### API
```
GET/POST  /scholarships                    → List & create
POST      /scholarships/{id}/apply         → Student applies
GET       /scholarships/{id}/applications  → Admin views applications
PATCH     /scholarships/applications/{id}/award → Award scholarship
GET       /student/scholarships            → Student's applications
```

---

## 9. Institution Events & Competition Management

### Database
```sql
CREATE TABLE institution_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    type ENUM('academic','sports','cultural','religious','other') DEFAULT 'other',
    event_date DATE NOT NULL,
    start_time TIME,
    end_time TIME,
    venue VARCHAR(150),
    target_audience ENUM('all','students','teachers','parents') DEFAULT 'all',
    program_ids JSON,           -- specific classes (null = all)
    registration_required TINYINT(1) DEFAULT 0,
    registration_deadline DATE NULL,
    max_participants INT NULL,
    created_by BIGINT UNSIGNED,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE event_registrations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    event_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('registered','attended','absent') DEFAULT 'registered',
    UNIQUE KEY unique_registration (event_id, student_id)
);

CREATE TABLE event_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    event_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    position INT,
    award VARCHAR(100),
    points INT DEFAULT 0,
    remarks TEXT,
    certificate_issued TINYINT(1) DEFAULT 0
);
```

### API
```
GET/POST  /events                        → Event list & create
POST      /events/{id}/register          → Student registers
PATCH     /events/{id}/attendance/{sid}  → Mark attendance
POST      /events/{id}/results           → Add results/winners
GET       /events/upcoming               → Upcoming events
GET       /student/events                → Student's registrations
```

---

## 10. Teacher Training & CPD Tracking

### Database
```sql
CREATE TABLE training_programs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    provider VARCHAR(150),
    type ENUM('workshop','seminar','online','conference','certification') DEFAULT 'workshop',
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    duration_hours INT,
    venue VARCHAR(150),
    cost DECIMAL(10,2) DEFAULT 0,
    funded_by ENUM('institution','teacher','external') DEFAULT 'institution',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE teacher_trainings (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    institution_id BIGINT UNSIGNED NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    program_id BIGINT UNSIGNED,
    title VARCHAR(150),            -- self-reported training
    type VARCHAR(50),
    completed_date DATE,
    duration_hours INT,
    certificate_path VARCHAR(255),
    status ENUM('planned','completed','cancelled') DEFAULT 'planned',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
);
```

### API
```
GET/POST  /training-programs               → Training CRUD
POST      /training-programs/{id}/enroll   → Enroll teacher
PATCH     /training-programs/{id}/complete → Mark complete + upload cert
GET       /teachers/{id}/trainings         → Teacher's CPD history
GET       /hr/cpd-report                   → Institution-wide CPD summary
```

---

## Feature Summary Table (All Modules)

| Module | Plan | Phase | DB Tables |
|--------|------|-------|-----------|
| Excel Student Import | All | 1 | student_import_logs |
| Excel Mark Upload | All | 1 | (uses results) |
| Fee Installment | Pro+ | 2 | fee_installment_plans, fee_installments |
| Homework Submission | All | 2 | homework_submissions |
| Online Exam/Quiz | Pro+ | 3 | online_exams, exam_questions, exam_attempts |
| Behavior Log | All | 2 | behavior_logs |
| Health Records | All | 2 | student_health_records |
| Certificate Generator | All | 3 | certificates |
| Visitor Management | All | 3 | visitor_logs |
| WhatsApp Notifications | Pro+ | 3 | (users.whatsapp_number) |
| Fee QR Code | All | 2 | (no new table) |
| Bulk Fee Reminder | All | 2 | (uses sms_logs) |
| Report Card Email | All | 2 | (uses email) |
| Bulk ID Card Print | All | 1 | (no new table) |
| Parent Meeting Scheduler | All | 2 | parent_meetings |
| Multi-Branch Support | Enterprise | 3 | (institutions.parent_institution_id) |
| Alumni Module | All | 3 | alumni |
| 2FA via OTP | Pro+ | 3 | otp_tokens |
| Per-Institution Rate Limiting | All | 2 | (Redis) |
| Zoom API Auto-Create | Enterprise | 4 | (online_classes.teacher_start_url) |
| AI Assistant | Pro+ | 4 | (no DB — API call) |
| Student Analytics | Pro+ | 3 | (aggregates existing) |
| Bus GPS Tracking (driver phone, RM - D268 (8)) | transport module (D47) | RM | transport_trips, vehicle_locations, transport_boardings |
| PWA Support | All | 3 | (frontend only) |
| Dark Mode | All | 2 | (institutions.primary_color) |
| Full Data Export | All | 3 | (no new table) |
| Exam Admit Card | All | 2 | (exams table extension) |
| Scholarship Management | Pro+ | 3 | scholarships, scholarship_applications |
| Events & Competitions | All | 3 | institution_events, event_registrations, event_results |
| Teacher CPD Tracking | All | 2 | training_programs, teacher_trainings |
