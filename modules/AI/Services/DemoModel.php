<?php

declare(strict_types=1);

namespace Modules\AI\Services;

use Modules\AI\Contracts\LanguageModel;

/**
 * Works without an API key or network: reads the conversation with simple
 * keyword rules, so companies (and tests) can try the AI screens. Clearly
 * less smart than a real model.
 */
class DemoModel implements LanguageModel
{
    private const PRICE = ['سعر', 'السعر', 'اسعار', 'أسعار', 'كم', 'بكم', 'تكلفة', 'التكلفة', 'عرض', 'price', 'cost', 'quote'];

    private const BUY = ['نبي', 'أبغى', 'ابغى', 'ابي', 'أبي', 'عايز', 'عاوز', 'عايزين', 'نريد', 'اشتراك', 'نشترك', 'نشتري', 'نبدأ', 'نبدا', 'التدريب', 'تعاقد', 'عقد', 'موافق', 'تمام', 'buy', 'start'];

    private const NEGATIVE = ['غالي', 'مش مهتم', 'غير مهتم', 'لا شكرا', 'لا شكراً', 'إلغاء', 'الغاء', 'شكوى', 'مشكلة', 'سيء', 'زعلان', 'expensive', 'cancel'];

    private const SAUDI = ['أبغى', 'ابغى', 'نبي', 'ابي', 'أبي', 'وش', 'زين', 'مره', 'يعطيك', 'حياك', 'هلا'];

    private const EGYPTIAN = ['عايز', 'عاوز', 'ازاي', 'إزاي', 'ايه', 'إيه', 'دلوقتي', 'كده', 'عايزين', 'بتاع', 'امتى'];

    public function structured(AiRequest $request): AiResult
    {
        if ($request->task !== 'conversation_insight') {
            throw new AiException(__('ai.errors.demo_task'));
        }

        $messages = (array) ($request->context['messages'] ?? []);
        $name = trim((string) ($request->context['customer'] ?? '')) ?: 'العميل';
        $first = explode(' ', $name)[0];

        $customerText = implode(' ', array_map(
            fn (array $m) => (string) $m['text'],
            array_filter($messages, fn (array $m) => $m['from'] === 'customer'),
        ));

        $price = $this->has($customerText, self::PRICE);
        $buy = $this->has($customerText, self::BUY);
        $negative = $this->has($customerText, self::NEGATIVE);
        $customerCount = count(array_filter($messages, fn (array $m) => $m['from'] === 'customer'));

        preg_match_all('/(\d+)\s*(مندوب|مناديب|مستخدم|مستخدمين|فرع|فروع|موظف|موظفين)/u', $customerText, $sizes, PREG_SET_ORDER);

        $score = 30 + ($price ? 20 : 0) + ($buy ? 25 : 0) + ($customerCount >= 2 ? 10 : 0) + ($sizes !== [] ? 10 : 0) - ($negative ? 30 : 0);
        $score = max(5, min(95, $score));
        $temperature = $score >= 70 ? 'hot' : ($score >= 40 ? 'warm' : 'cold');

        $intent = match (true) {
            $negative => 'complaint',
            $buy && $price => 'purchase',
            $price => 'pricing',
            $buy => 'purchase',
            default => 'inquiry',
        };

        $dialect = match (true) {
            preg_match('/\p{Arabic}/u', $customerText) !== 1 && $customerText !== '' => 'English',
            $this->has($customerText, self::SAUDI) => 'سعودي',
            $this->has($customerText, self::EGYPTIAN) => 'مصري',
            default => 'عربي فصيح',
        };

        $last = '';
        foreach (array_reverse($messages) as $message) {
            if ($message['from'] === 'customer' && trim((string) $message['text']) !== '') {
                $last = mb_strimwidth(trim((string) $message['text']), 0, 90, '…');
                break;
            }
        }

        $topic = match ($intent) {
            'purchase' => 'مهتم بالشراء ويسأل عن التفاصيل',
            'pricing' => 'يسأل عن السعر',
            'complaint' => 'عنده اعتراض أو مشكلة',
            default => 'يستفسر عن الخدمة',
        };

        $keyPoints = array_map(fn (array $m) => "{$m[2]}: {$m[1]}", $sizes);

        if ($last !== '') {
            $keyPoints[] = "آخر رسالة: «{$last}»";
        }

        return new AiResult(
            data: [
                'summary' => "{$name} {$topic}".($sizes !== [] ? ' (ذكر حجم فريقه)' : '').'.',
                'key_points' => array_slice($keyPoints, 0, 5),
                'intent' => $intent,
                'sentiment' => $negative ? 'negative' : ($buy || $price ? 'positive' : 'neutral'),
                'score' => $score,
                'temperature' => $temperature,
                'reasons' => array_values(array_filter([
                    $price ? 'سأل عن السعر' : null,
                    $buy ? 'عبّر عن رغبة في الشراء أو البدء' : null,
                    $sizes !== [] ? 'ذكر حجم الشركة أو الفريق' : null,
                    $negative ? 'أبدى اعتراضاً' : null,
                    $customerCount >= 2 ? 'تفاعل بأكثر من رسالة' : null,
                ])) ?: ['لا توجد إشارات واضحة بعد'],
                'next_step' => match ($intent) {
                    'purchase' => 'أرسل عرض السعر النهائي واتفق على موعد البدء.',
                    'pricing' => 'اسأل عن عدد المستخدمين ثم أرسل عرض سعر اليوم واقترح مكالمة قصيرة.',
                    'complaint' => 'اعتذر واتصل به اليوم لحل المشكلة.',
                    default => 'اسأل عن احتياجه وحجم شركته لتحديد العرض المناسب.',
                },
                'replies' => $this->replies($dialect, $intent, $first),
                'language' => $dialect,
            ],
            model: 'demo',
        );
    }

    /**
     * @return list<string>
     */
    private function replies(string $dialect, string $intent, string $name): array
    {
        if ($dialect === 'English') {
            return [
                "Hi {$name}, thanks for reaching out! How many users would you need? I'll send you a quote today.",
                'Would a quick 15-minute call tomorrow work for you?',
                "I'm sending you the details and pricing now.",
            ];
        }

        if ($dialect === 'مصري') {
            return match ($intent) {
                'complaint' => ["أستاذ {$name}، حقك علينا جداً. ممكن أكلمك النهارده نحل الموضوع؟", 'آسفين على اللي حصل، قولي التفاصيل وأنا متابع بنفسي.', 'هنحلها في أسرع وقت، ممكن رقم الطلب؟'],
                default => ["أهلاً أستاذ {$name}، نورتنا! عشان أبعتلك سعر دقيق: عندكم كام مستخدم؟", 'ممكن نعمل مكالمة ربع ساعة بكرة أوريك النظام؟', 'هبعتلك عرض السعر والتفاصيل النهارده إن شاء الله.'],
            };
        }

        if ($dialect === 'سعودي') {
            return match ($intent) {
                'complaint' => ["أستاذ {$name}، نعتذر منك وحقك علينا. يناسبك أتصل عليك اليوم نحلها؟", 'عطني التفاصيل وأتابعها معك بنفسي.', 'إن شاء الله نحلها بأسرع وقت.'],
                default => ["هلا أستاذ {$name}، حياك الله! عشان أعطيك سعر دقيق: كم عدد المستخدمين عندكم؟", 'يناسبك نسوي اتصال ربع ساعة بكرة أوريك النظام؟', 'أرسل لك عرض السعر والتفاصيل اليوم إن شاء الله.'],
            };
        }

        return match ($intent) {
            'complaint' => ["أستاذ {$name}، نعتذر عن ذلك. هل يناسبك أن نتصل بك اليوم لحل المشكلة؟", 'نرجو تزويدنا بالتفاصيل وسنتابع معك مباشرة.', 'سنعمل على حلها في أسرع وقت.'],
            default => ["أهلاً أستاذ {$name}، شكراً لتواصلك! لنرسل لك سعراً دقيقاً: كم عدد المستخدمين لديكم؟", 'هل يناسبك اتصال قصير غداً لنعرض لك النظام؟', 'سنرسل لك عرض السعر والتفاصيل اليوم.'],
        };
    }

    /**
     * @param  list<string>  $words
     */
    private function has(string $text, array $words): bool
    {
        foreach ($words as $word) {
            // Arabic often glues "and"/"so" to the word: ونبي، فكم.
            if (preg_match('/(^|[^\p{L}])(و|ف)?'.preg_quote($word, '/').'([^\p{L}]|$)/iu', $text) === 1) {
                return true;
            }
        }

        return false;
    }
}
