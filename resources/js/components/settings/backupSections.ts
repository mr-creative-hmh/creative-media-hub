import type { BackupSectionOption } from '@/components/settings/types';

/** Selective database sections that can be restored from a backup. */
export const availableSections: BackupSectionOption[] = [
    {
        id: 'movies',
        labelEn: 'Movies & Collections',
        labelAr: 'الأفلام والمجموعات',
        descEn: 'Standalone movies, collections, file paths & movie genres',
        descAr: 'فهارس الأفلام، المجموعات، مسارات الملفات وتصنيفات الأفلام',
        icon: 'Film',
        countKey: 'media_items',
    },
    {
        id: 'series',
        labelEn: 'TV Series, Seasons & Episodes',
        labelAr: 'المسلسلات والمواسم والحلقات',
        descEn: 'TV shows, season catalogs, episode data & TV genres',
        descAr: 'المسلسلات، فهارس المواسم، بيانات الحلقات وتصنيفات المسلسلات',
        icon: 'Tv',
        countKey: 'series',
    },
    {
        id: 'subtitles',
        labelEn: 'Subtitles',
        labelAr: 'الترجمات المزامنة',
        descEn: 'All external and embedded subtitle records & language tags',
        descAr: 'سجلات ملفات الترجمة الخارجية والمدمجة وعلامات اللغات',
        icon: 'FileText',
        countKey: 'subtitles',
    },
    {
        id: 'settings',
        labelEn: 'System Settings & API Keys',
        labelAr: 'إعدادات النظام ومفاتيح الربط',
        descEn: 'API keys, provider priorities, library configs & preferences',
        descAr: 'مفاتيح API، أولويات المزودين، إعدادات المكتبة والخيارات',
        icon: 'SettingsIcon',
        countKey: null,
    },
    {
        id: 'watch_history',
        labelEn: 'Watch History & Progress',
        labelAr: 'سجل المشاهدة والتقدم',
        descEn: 'Resume timestamps, watched episodes & play history',
        descAr: 'نقاط الاستئناف، الحلقات المكتملة وسجل التشغيل',
        icon: 'Clock',
        countKey: null,
    },
];
