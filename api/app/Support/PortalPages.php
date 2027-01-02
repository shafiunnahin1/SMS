<?php

namespace App\Support;

use App\Models\PortalPageSetting;
use Illuminate\Http\Request;

// D322 (6) ACC.7: the student and parent portal pages (keys as frontend/src/nav/menu.js) and the API paths each page uses.
// A page set "off" leaves the menu and its API answers 403 portal_page_off; "view" answers 403 portal_page_view_only to a change.
// No setting = "respond" (everything on, as before). Dashboard is always on. Pages whose API is shared with other roles (routine,
// calendar, notices, AI, the student's class page) are hidden from the menu when off; the paths below are the portal's own.
final class PortalPages
{
    public const MODES = ['off', 'view', 'respond'];

    public const PAGES = [
        'student' => [
            'my-class' => null, 'attendance' => '#^student/attendance#', 'routine' => null, 'calendar' => null,
            'homework' => '#^student/homework#', 'syllabus' => '#^student/syllabus#', 'online-class' => '#^student/online-classes#',
            'materials' => '#^student/qb/(concepts|resources)#', 'results' => '#^student/(results|final-results|exams/)#',
            'question-bank' => '#^student/qb/(questions|curriculum|packs|validity|orders|wallet-orders|lists|reads|comments)#',
            'qb-quizzes' => '#^student/qb/(quizzes|quiz-packages|attempts)#', 'practice' => '#^student/qb/practice#',
            'mistakes' => '#^student/qb/mistakes#', 'quiz' => '#^student/online-exams#', 'ai' => null, 'fees' => '#^student/fees#',
            'wallet' => '#^student/wallet#', 'scholarships' => '#^student/scholarships#', 'awards' => '#^student/(awards|events)#',
            'notices' => null, 'library' => '#^student/library#', 'transport' => '#^student/transport#', 'hostel' => '#^student/hostel#',
            'analytics' => '#^student/analytics#',
        ],
        'parent' => [
            'attendance' => '#^parent/children/\d+/attendance#', 'leave' => '#^parent/(leave-requests|children/\d+/leave-requests)#',
            'homework' => '#^parent/homework#', 'calendar' => null, 'syllabus' => '#^parent/children/\d+/syllabus#',
            'online-class' => '#^parent/children/\d+/online-classes#', 'results' => '#^parent/children/\d+/(results|final-results)#',
            'quiz' => '#^parent/children/\d+/online-exams#', 'ai' => null, 'fees' => '#^parent/(fees|online-payments)#',
            'scholarships' => '#^parent/children/\d+/scholarships#', 'awards' => '#^parent/children/\d+/awards#', 'messages' => '#^messages#',
            'testimonial' => '#^parent/testimonials#', 'notices' => null, 'meetings' => '#^parent/meetings#',
            'library' => '#^parent/children/\d+/library#', 'transport' => '#^parent/children/\d+/transport#',
            'hostel' => '#^parent/children/\d+/hostel#', 'hifz' => '#^parent/children/\d+/hifz#',
            'behavior' => '#^parent/children/\d+/behavior#', 'health' => '#^parent/children/\d+/health#',
            'analytics' => '#^parent/children/\d+/analytics#',
        ],
    ];

    /** page => mode for one portal (only pages that are not "respond") */
    public static function settings(string $portal): array
    {
        return PortalPageSetting::where('portal', $portal)->where('mode', '!=', 'respond')->pluck('mode', 'page_key')
            ->only(array_keys(self::PAGES[$portal]))->all();
    }

    /** null = allowed; otherwise the error code */
    public static function refusal(Request $request, ?object $user): ?string
    {
        $portal = $user?->role;
        if (! in_array($portal, ['student', 'parent'], true)) {
            return null;
        }
        $path = preg_replace('#^api/v1/#', '', $request->path());
        foreach (self::PAGES[$portal] as $key => $pattern) {
            if ($pattern !== null && preg_match($pattern, $path)) {
                $mode = PortalPageSetting::where('portal', $portal)->where('page_key', $key)->value('mode') ?? 'respond';
                if ($mode === 'off') {
                    return 'portal_page_off';
                }
                if ($mode === 'view' && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
                    return 'portal_page_view_only';
                }
                return null;
            }
        }
        return null;
    }
}
