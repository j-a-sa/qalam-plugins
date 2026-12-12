<?php

namespace QalamPrayerTimes;

final class Cities
{
    public const ALL = [
        'riyadh' => ['ar' => 'الرياض', 'en' => 'Riyadh', 'lat' => 24.7136, 'lng' => 46.6753],
        'jeddah' => ['ar' => 'جدة', 'en' => 'Jeddah', 'lat' => 21.4858, 'lng' => 39.1925],
        'makkah' => ['ar' => 'مكة المكرمة', 'en' => 'Makkah', 'lat' => 21.4225, 'lng' => 39.8262],
        'madinah' => ['ar' => 'المدينة المنورة', 'en' => 'Madinah', 'lat' => 24.4672, 'lng' => 39.6112],
        'dammam' => ['ar' => 'الدمام', 'en' => 'Dammam', 'lat' => 26.4207, 'lng' => 50.0888],
        'khobar' => ['ar' => 'الخبر', 'en' => 'Al Khobar', 'lat' => 26.2172, 'lng' => 50.1971],
        'ahsa' => ['ar' => 'الأحساء', 'en' => 'Al Ahsa', 'lat' => 25.3833, 'lng' => 49.5833],
        'taif' => ['ar' => 'الطائف', 'en' => 'Taif', 'lat' => 21.2703, 'lng' => 40.4158],
        'abha' => ['ar' => 'أبها', 'en' => 'Abha', 'lat' => 18.2164, 'lng' => 42.5053],
        'khamis' => ['ar' => 'خميس مشيط', 'en' => 'Khamis Mushait', 'lat' => 18.3, 'lng' => 42.7333],
        'tabuk' => ['ar' => 'تبوك', 'en' => 'Tabuk', 'lat' => 28.3838, 'lng' => 36.555],
        'buraidah' => ['ar' => 'بريدة', 'en' => 'Buraidah', 'lat' => 26.3592, 'lng' => 43.9818],
        'hail' => ['ar' => 'حائل', 'en' => 'Hail', 'lat' => 27.5114, 'lng' => 41.7208],
        'jazan' => ['ar' => 'جازان', 'en' => 'Jazan', 'lat' => 16.8892, 'lng' => 42.5511],
        'najran' => ['ar' => 'نجران', 'en' => 'Najran', 'lat' => 17.4917, 'lng' => 44.1322],
        'yanbu' => ['ar' => 'ينبع', 'en' => 'Yanbu', 'lat' => 24.0895, 'lng' => 38.0618],
        'jubail' => ['ar' => 'الجبيل', 'en' => 'Jubail', 'lat' => 27.0174, 'lng' => 49.6225],
        'arar' => ['ar' => 'عرعر', 'en' => 'Arar', 'lat' => 30.9753, 'lng' => 41.0381],
        'sakaka' => ['ar' => 'سكاكا', 'en' => 'Sakaka', 'lat' => 29.9697, 'lng' => 40.2064],
        'baha' => ['ar' => 'الباحة', 'en' => 'Al Baha', 'lat' => 20.0129, 'lng' => 41.4677],
    ];

    public static function options(?string $locale = null): array
    {
        $locale = $locale === 'en' ? 'en' : 'ar';

        return array_map(fn (array $city) => $city[$locale], self::ALL);
    }
}
