<?php

namespace App\Http\Controllers;

use App\Actions\MemberPassbook;
use App\Models\Member;
use App\Models\Society;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class MemberPassbookController extends Controller
{
    public function show(Request $request, Member $member, MemberPassbook $passbook): Response
    {
        [$year, $data] = $this->data($request, $member, $passbook);

        return Inertia::render('membership/passbook', [
            'copy' => __('member-passbook'),
            'member' => $this->member($member),
            'year' => $year,
            ...$this->serialize($data),
            'printUrl' => route('member-register.passbook-print', ['member' => $member, 'year' => $year]),
        ]);
    }

    public function print(Request $request, Member $member, MemberPassbook $passbook, ?string $backUrl = null): HttpResponse
    {
        [$year, $data] = $this->data($request, $member, $passbook);
        $society = Society::query()->whereKey($member->society_id)->firstOrFail();
        $english = app()->isLocale('en');

        return response()->view('membership.passbook-print', [
            'societyName' => $english ? ($society->name_en ?? $society->name_bn) : $society->name_bn,
            'registration' => $society->registration_number,
            'member' => $this->member($member),
            'year' => $year,
            'rows' => $data['rows'],
            'opening' => $data['opening'],
            'closing' => $data['closing'],
            'money' => fn (int $paisa): string => $this->money($paisa),
            'backUrl' => $backUrl ?? route('member-register.passbook', ['member' => $member, 'year' => $year]),
        ], headers: ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** @return array{0: ?int, 1: array<string, mixed>} */
    private function data(Request $request, Member $member, MemberPassbook $passbook): array
    {
        abort_unless(Society::query()->where('code', 'kalinagar')->whereKey($member->society_id)->exists(), 404);
        $year = $request->integer('year') ?: null;
        if ($year !== null && ($year < 2000 || $year > 2100)) {
            $year = null;
        }

        return [$year, $passbook->build($member, $year)];
    }

    /** @return array{id: int, number: string, name: string} */
    private function member(Member $member): array
    {
        $application = $member->application;

        return [
            'id' => (int) $member->getKey(),
            'number' => $member->member_number,
            'name' => app()->isLocale('en') ? ($application->name_en ?? $application->name_bn) : $application->name_bn,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function serialize(array $data): array
    {
        $strings = fn (array $values): array => array_map(fn ($value) => is_int($value) ? (string) $value : $value, $values);

        return [
            'rows' => array_map($strings, $data['rows']),
            'opening' => $strings($data['opening']),
            'closing' => $strings($data['closing']),
            'years' => $data['years'],
        ];
    }

    private function money(int $paisa): string
    {
        $sign = $paisa < 0 ? '−' : '';
        $paisa = abs($paisa);
        $whole = (string) intdiv($paisa, 100);
        $grouped = strlen($whole) <= 3 ? $whole
            : str_replace(' ', '', ltrim(implode(',', str_split(str_pad(substr($whole, 0, -3), (int) ceil((strlen($whole) - 3) / 2) * 2, ' ', STR_PAD_LEFT), 2)), ' ')).','.substr($whole, -3);
        $text = $sign.$grouped.'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);

        return app()->isLocale('bn') ? strtr($text, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $text;
    }
}
