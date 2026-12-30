<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportToolsController
{
    public function calories(Request $request): JsonResponse
    {
        $data = $request->validate([
            'age' => ['required', 'integer', 'between:18,80'],
            'weight' => ['required', 'numeric', 'between:35,250'],
            'height' => ['required', 'numeric', 'between:130,220'],
            'sex' => ['required', Rule::in(['female', 'male'])],
            'activity' => ['required', Rule::in(['1.2', '1.375', '1.55', '1.725'])],
            'goal' => ['required', Rule::in(['maintain', 'lose', 'gain'])],
        ]);
        $offset = $data['sex'] === 'male' ? 5 : -161;
        $base = 10 * $data['weight'] + 6.25 * $data['height'] - 5 * $data['age'] + $offset;

        return response()->json(['data' => [
            'maintenance_kcal' => (int) round($base * (float) $data['activity']),
            'goal' => $data['goal'], 'unit' => 'kcal/day',
            'note' => 'تقدير إرشادي لاحتياج المحافظة لدى البالغين. يظهر الهدف كتوضيح للنتيجة.',
        ]]);
    }

    public function questions(): JsonResponse
    {
        return response()->json(['data' => $this->entries()]);
    }

    public function answer(Request $request): JsonResponse
    {
        $data = $request->validate(['question' => ['required', 'string', 'max:180']]);
        $query = $this->normalize($data['question']);
        $entries = $this->entries();
        foreach ($entries as $entry) {
            if ($query === $this->normalize($entry['question'])) {
                return response()->json(['data' => ['found' => true] + $entry]);
            }
        }

        return response()->json(['data' => [
            'found' => false, 'message' => 'ما في إجابة معتمدة لهذا السؤال. تواصل مع إدارة النادي أو جرّب سؤالًا من القائمة.',
            'suggestions' => array_column($entries, 'question'),
        ]]);
    }

    private function entries(): array
    {
        return [
            ['question' => 'كيف أشترك في باقة؟', 'answer' => 'اختر الباقة ثم راجع السعر والمدة. بعد تأكيد الدفع ستظهر حالة اشتراكك في صفحة اشتراكي.'],
            ['question' => 'كيف أحجز زيارة؟', 'answer' => 'افتح صفحة النادي، اختر النشاط والموعد، ثم راجع الحالة في حجوزاتي.'],
            ['question' => 'كيف أسجل حضوري؟', 'answer' => 'افتح رمز الحضور في لوحة العضو واعرضه على صاحب النادي أثناء دخولك.'],
            ['question' => 'كيف أبدأ نشاطي الرياضي؟', 'answer' => 'ابدأ بنشاط يناسب قدرتك الحالية، وزد الجهد تدريجيًا. اسأل مدرب النادي عن خطة مناسبة لأهدافك.'],
            ['question' => 'ماذا تعني السعرات اليومية؟', 'answer' => 'هي تقدير للطاقة اللازمة للمحافظة على الوزن بناءً على بياناتك ونشاطك. تعرضها الحاسبة لأغراض إرشادية.'],
        ];
    }

    private function normalize(string $value): string
    {
        $value = strtr($value, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ـ' => '']);
        $value = preg_replace('/\p{Mn}+/u', '', $value);

        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value));
    }
}
