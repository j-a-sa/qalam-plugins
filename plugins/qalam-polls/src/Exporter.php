<?php

namespace QalamPolls;

use QalamPolls\Models\Poll;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class Exporter
{
    public static function download(Poll $poll): StreamedResponse
    {
        $questions = (array) $poll->questions;
        $labels = [];

        foreach ($questions as $question) {
            foreach ($question['options'] as $option) {
                $labels[$option['id']] = $option['label'];
            }
        }

        return response()->streamDownload(function () use ($poll, $questions, $labels) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            $head = [__('qalam-polls::messages.answered_at')];

            if ($poll->kind === 'quiz') {
                $head[] = __('qalam-polls::messages.score');
            }

            fputcsv($out, array_map([self::class, 'cell'], array_merge($head, array_column($questions, 'label'))));

            $poll->responses()->orderBy('id')->chunkById(500, function ($responses) use ($out, $poll, $questions, $labels) {
                foreach ($responses as $response) {
                    $row = [$response->created_at?->toDateTimeString()];

                    if ($poll->kind === 'quiz') {
                        $row[] = $response->score;
                    }

                    foreach ($questions as $question) {
                        $value = $response->answers[$question['id']] ?? '';
                        $row[] = is_array($value)
                            ? implode(' | ', array_map(fn ($id) => $labels[$id] ?? $id, $value))
                            : (is_string($value) && isset($labels[$value]) ? $labels[$value] : $value);
                    }

                    fputcsv($out, array_map([self::class, 'cell'], $row));
                }
            });

            fclose($out);
        }, $poll->slug.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Spreadsheet apps run a cell that starts with = + - @ as a formula; a leading quote keeps it text. */
    public static function cell(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
