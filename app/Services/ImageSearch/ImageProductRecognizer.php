<?php

namespace App\Services\ImageSearch;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Image search, step 1: what product is in the customer's photo? Asks OpenAI (the same
 * request as taksh-admin's) and returns a short search phrase, the way a shopper would type
 * it, plus a few broader phrases to fall back on. The search itself stays the normal keyword
 * search, so results follow the same location / Quick-or-Standard rules as typed search.
 *
 * The photo is sent to OpenAI and never stored here.
 */
class ImageProductRecognizer
{
    private const TIMEOUT = 25;

    /** Is an OpenAI key set? Without one, image search is switched off (503). */
    public static function configured(): bool
    {
        return (bool) config('services.openai.key');
    }

    /**
     * @return array{ok:true, is_product:bool, query:string, label:string, alternatives:array<int,string>}
     *            |array{ok:false, error:string}
     */
    public function recognize(UploadedFile $image): array
    {
        $mime = $image->getMimeType() ?: 'image/jpeg';
        $data = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($image->getRealPath()));

        try {
            $response = Http::timeout(self::TIMEOUT)
                ->withToken((string) config('services.openai.key'))
                ->acceptJson()
                ->post('https://api.openai.com/v1/responses', $this->request($data));
        } catch (\Throwable $e) {
            Log::warning('Image search could not reach OpenAI', ['error' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'unreachable'];
        }

        if ($response->failed()) {
            Log::warning('Image search refused by OpenAI', ['http' => $response->status(), 'body' => $response->json()]);

            return ['ok' => false, 'error' => 'refused'];
        }

        return $this->read($response->json() ?? []);
    }

    private function request(string $imageDataUrl): array
    {
        return [
            'model' => config('services.openai.vision_model'),
            'reasoning' => ['effort' => 'low'],
            'max_output_tokens' => 600,
            'instructions' => 'You help shoppers of an Indian online store (groceries, food, household, '
                .'personal care, electronics, fashion, home goods) find a product from a photo. '
                .'Look at the main product in the photo. '
                .'query: what a shopper would type in English to find it, 1 to 4 words, brand first when '
                .'the brand is readable (e.g. "Amul butter", "Parle-G biscuits", "Samsung phone"). '
                .'label: the product as you see it, under 8 words. '
                .'alternatives: up to 3 broader English search phrases, most specific first '
                .'(e.g. "butter", "dairy products"). '
                .'is_product: false when the photo shows no product a store could sell (a person, a '
                .'landscape, a blank or unreadable picture); then leave query empty.',
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => 'Which product is this?'],
                    ['type' => 'input_image', 'image_url' => $imageDataUrl, 'detail' => 'low'],
                ],
            ]],
            'text' => ['format' => [
                'type' => 'json_schema',
                'name' => 'image_product',
                'strict' => true,
                'schema' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['is_product', 'query', 'label', 'alternatives'],
                    'properties' => [
                        'is_product' => ['type' => 'boolean'],
                        'query' => ['type' => 'string'],
                        'label' => ['type' => 'string'],
                        'alternatives' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
            ]],
        ];
    }

    /** Pull the JSON answer out of the response and tidy it. */
    private function read(array $body): array
    {
        $text = collect($body['output'] ?? [])
            ->where('type', 'message')
            ->flatMap(fn ($message) => $message['content'] ?? [])
            ->firstWhere('type', 'output_text')['text'] ?? null;

        $answer = json_decode((string) $text, true);
        if (! is_array($answer)) {
            Log::warning('Image search got no readable answer', ['status' => $body['status'] ?? null]);

            return ['ok' => false, 'error' => 'unreadable'];
        }

        $clean = fn ($s) => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $s)), 0, 60);
        $query = $clean($answer['query'] ?? '');
        $alternatives = collect($answer['alternatives'] ?? [])
            ->map($clean)
            ->filter(fn ($s) => $s !== '' && mb_strtolower($s) !== mb_strtolower($query))
            ->unique()
            ->take(3)
            ->values()
            ->all();

        return [
            'ok' => true,
            'is_product' => (bool) ($answer['is_product'] ?? false) && $query !== '',
            'query' => $query,
            'label' => $clean($answer['label'] ?? $query),
            'alternatives' => $alternatives,
        ];
    }
}
