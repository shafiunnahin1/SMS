import { AlertCircle, AlertTriangle, Archive, Award, BadgeCheck, BadgePercent, Banknote, BarChart3, BedDouble, BellRing, BookHeart, BookMarked, BookOpen, BookOpenCheck, BookText, Briefcase, Building, Building2, Bus, CalendarCheck, CalendarClock, CalendarDays, CalendarOff, CalendarPlus, CalendarRange, ClipboardCheck, ClipboardList, Clock, Contact, CreditCard, DoorOpen, Download, FileCheck, FilePen, FileText, Folder, FolderOpen, Gift, Globe, GraduationCap, HandCoins, HandHeart, Handshake, Hash, HeartHandshake, HeartPulse, IdCard, KeyRound, Landmark, Languages, Layers, LayoutDashboard, Library, LifeBuoy, LineChart, Link, ListChecks, ListOrdered, ListTree, Mail, MapPin, Medal, Megaphone, MessageCircle, MessageSquare, MonitorCheck, NotebookPen, Package, Palette, PartyPopper, PiggyBank, Plane, Presentation, Receipt, Repeat, Router, Scale, ScanLine, School, Search, Send, Settings, Sheet, ShieldCheck, Siren, SlidersHorizontal, Smile, Sparkles, Split, Tags, Ticket, ToggleLeft, TrendingUp, Trophy, BadgeX, Upload, UserCog, UserPlus, UserRound, Users, UsersRound, Video, Wallet, Circle } from 'lucide-react'

// The icon names used by nav/menu.js (strings in the spec's menu data) -> lucide components; explicit so the bundle stays small
export const NAV_ICONS = { AlertCircle, AlertTriangle, Archive, Award, BadgeCheck, BadgePercent, Banknote, BarChart3, BedDouble, BellRing, BookHeart, BookMarked, BookOpen, BookOpenCheck, BookText, Briefcase, Building, Building2, Bus, CalendarCheck, CalendarClock, CalendarDays, CalendarOff, CalendarPlus, CalendarRange, ClipboardCheck, ClipboardList, Clock, Contact, CreditCard, DoorOpen, Download, FileCheck, FilePen, FileText, Folder, FolderOpen, Gift, Globe, GraduationCap, HandCoins, HandHeart, Handshake, Hash, HeartHandshake, HeartPulse, IdCard, KeyRound, Landmark, Languages, Layers, LayoutDashboard, Library, LifeBuoy, LineChart, Link, ListChecks, ListOrdered, ListTree, Mail, MapPin, Medal, Megaphone, MessageCircle, MessageSquare, MonitorCheck, NotebookPen, Package, Palette, PartyPopper, PiggyBank, Plane, Presentation, Receipt, Repeat, Router, Scale, ScanLine, School, Search, Send, Settings, Sheet, ShieldCheck, Siren, SlidersHorizontal, Smile, Sparkles, Split, Tags, Ticket, ToggleLeft, TrendingUp, Trophy, BadgeX, Upload, UserCog, UserPlus, UserRound, Users, UsersRound, Video, Wallet }

// D313 MNU.4: an icon for every menu item that names none in nav/menu.js (by item key; the same keys serve every role's menu)
export const ITEM_ICONS = {
  students: 'Users', teachers: 'GraduationCap', 'staff-accounts': 'UserCog', 'hr-staff': 'Contact', leads: 'UserPlus', admission: 'ClipboardList',
  'id-cards': 'IdCard', certificates: 'Award', alumni: 'UsersRound',
  attendance: 'CalendarCheck', 'period-att': 'ListChecks', 'student-leave': 'CalendarOff', devices: 'ScanLine',
  programs: 'School', batches: 'Layers', 'next-year': 'CalendarPlus', 'roll-setup': 'ListOrdered', 'year-sections': 'Split', 'year-end': 'CalendarPlus', subjects: 'BookOpen',
  routine: 'CalendarClock', substitution: 'Repeat', calendar: 'CalendarDays', syllabus: 'BookOpenCheck', homework: 'NotebookPen', 'online-class': 'Video', promotion: 'TrendingUp',
  results: 'FileCheck', exams: 'ClipboardCheck', 'question-bank': 'Library', ai: 'Sparkles', 'qb-papers': 'FileText', 'study-materials': 'FolderOpen',
  'qb-spending': 'Receipt', 'qb-comments': 'MessageCircle', 'admit-cards': 'Ticket', 'merit-list': 'Trophy', 'result-sheets': 'Sheet', quiz: 'MonitorCheck',
  collect: 'HandCoins', dues: 'AlertCircle', 'fee-reminders': 'BellRing', installments: 'CalendarRange', categories: 'Tags', waivers: 'BadgePercent', online: 'CreditCard', refunds: 'BadgeX',
  scholarships: 'Medal', expenses: 'Wallet', cashbook: 'BookText', teacher_payouts: 'Banknote', payouts: 'Banknote', 'acc-vouchers': 'Receipt',
  'acc-accounts': 'ListTree', 'acc-budgets': 'PiggyBank', 'acc-bank': 'Landmark', 'acc-reports': 'LineChart',
  notices: 'Megaphone', letters: 'Mail', sms: 'MessageSquare', 'sms-templates': 'FileText', 'sms-campaigns': 'Send', emergency: 'Siren', meetings: 'Handshake', events: 'PartyPopper',
  departments: 'Building2', 'people-access': 'ShieldCheck', handover: 'KeyRound', 'staff-mode': 'ToggleLeft', 'hr-salaries': 'Sheet', 'hr-components': 'SlidersHorizontal', 'hr-revisions': 'FilePen',
  'hr-increments': 'TrendingUp', 'hr-bonus': 'Gift', 'hr-adjustments': 'Scale', 'hr-advances': 'HandCoins', 'hr-payroll': 'Banknote', 'hr-pf': 'PiggyBank',
  leave: 'Plane', 't-att': 'Clock', 'late-days': 'CalendarCheck', 'hr-reports': 'BarChart3', cpd: 'Presentation',
  library: 'Library', transport: 'Bus', gps: 'MapPin', hostel: 'BedDouble', inventory: 'Package', visitors: 'DoorOpen',
  hifz: 'BookHeart', behavior: 'Smile', health: 'HeartPulse', risk: 'AlertTriangle', 'don-donors': 'HeartHandshake', 'don-funds': 'Landmark',
  'don-campaigns': 'Megaphone', 'don-list': 'HandHeart', analytics: 'LineChart', 'ai-help': 'LifeBuoy', reports: 'BarChart3',
  general: 'Settings', branches: 'Building', appearance: 'Palette', website: 'Globe', domain: 'Link', payments: 'CreditCard', 'sms-sender': 'MessageCircle',
  presence: 'Router', memo: 'Hash', madrasa: 'BookMarked', 'memo-register': 'Archive', terms: 'Languages', imports: 'Upload', exports: 'Download', support: 'LifeBuoy',
  subscription: 'BadgeCheck', wallet: 'Wallet', profile: 'UserRound', dashboard: 'LayoutDashboard',
}
export const navIcon = (name) => NAV_ICONS[name] ?? Circle
export const itemIcon = (item) => navIcon(item.icon ?? ITEM_ICONS[item.key])
