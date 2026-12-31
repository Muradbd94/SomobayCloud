<?php

namespace App\Actions;

use App\Auth\LoginIdentifier;
use App\Models\MembershipApplication;
use App\Models\Society;
use App\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

/**
 * Imports a member list as pending membership applications. A dry run validates every row and finds duplicates;
 * a second person approves the batch. Imported people then follow the normal verification and admission review,
 * so an import never creates active members or balances.
 */
class MemberImport
{
    public const SUBMIT = 'membership.import.submit';

    public const REVIEW = 'membership.import.review';

    public const COLUMNS = ['name_bn', 'name_en', 'mobile', 'date_of_birth', 'national_id', 'father_name', 'mother_name', 'spouse_name', 'occupation', 'present_address', 'permanent_address'];

    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    public function dryRun(Society $society, User $actor, string $fileName, string $contents): int
    {
        $this->authorize($actor, self::SUBMIT);
        $records = $this->parse($contents);
        $seenIds = [];
        $seenMobiles = [];
        $rows = [];
        foreach ($records as $index => $record) {
            [$row, $errors] = $this->validate($society, $record);
            if ($row['national_id_digest'] !== null && isset($seenIds[$row['national_id_digest']])) {
                $errors[] = __('member-import.errors.duplicate_in_file', ['row' => $seenIds[$row['national_id_digest']]]);
            }
            if ($row['mobile'] !== null && isset($seenMobiles[$row['mobile']])) {
                $errors[] = __('member-import.errors.mobile_in_file', ['row' => $seenMobiles[$row['mobile']]]);
            }
            $seenIds[$row['national_id_digest'] ?? 'none-'.$index] = $index + 2;
            if ($row['mobile'] !== null) {
                $seenMobiles[$row['mobile']] ??= $index + 2;
            }
            $rows[] = [...$row, 'row_number' => $index + 2, 'errors' => $errors === [] ? null : json_encode($errors, JSON_UNESCAPED_UNICODE)];
        }

        return DB::transaction(function () use ($society, $actor, $fileName, $rows): int {
            $id = DB::table('member_import_batches')->insertGetId([
                'society_id' => $society->id, 'file_name' => mb_substr($fileName, 0, 255), 'row_count' => count($rows),
                'valid_count' => count(array_filter($rows, fn (array $row): bool => $row['errors'] === null)),
                'submitted_by' => $actor->id, 'submitted_at' => now(),
            ]);
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('member_import_rows')->insert(array_map(fn (array $row): array => [...$row, 'member_import_batch_id' => $id], $chunk));
            }

            return $id;
        });
    }

    public function review(Society $society, User $actor, int $batchId, bool $approved, string $decision): int
    {
        $this->authorize($actor, self::REVIEW);
        $decision = trim($decision);
        if ($decision === '' || mb_strlen($decision) > 255) {
            throw new InvalidArgumentException('A decision reference is required.');
        }

        return DB::transaction(function () use ($society, $actor, $batchId, $approved, $decision): int {
            $batch = DB::table('member_import_batches')->where('society_id', $society->id)->where('id', $batchId)->lockForUpdate()->first();
            if ($batch === null || $batch->reviewed_at !== null) {
                throw new DomainException('This import has already been decided.');
            }
            if ((int) $batch->submitted_by === $actor->id) {
                throw new AuthorizationException;
            }
            $created = 0;
            if ($approved) {
                foreach (DB::table('member_import_rows')->where('member_import_batch_id', $batchId)->whereNull('errors')->orderBy('row_number')->get() as $row) {
                    try {
                        $application = MembershipApplication::query()->forceCreate([
                            ...(array) json_decode((string) $row->details, true),
                            'society_id' => $society->id, 'submitted_by' => (int) $batch->submitted_by, 'name_bn' => $row->name_bn,
                            'name_en' => $row->name_en, 'mobile' => $row->mobile, 'date_of_birth' => $row->date_of_birth,
                            'national_id' => Crypt::decryptString((string) $row->national_id), 'national_id_digest' => $row->national_id_digest,
                        ]);
                        DB::table('member_import_rows')->where('id', $row->id)->update(['membership_application_id' => $application->getKey()]);
                        $created++;
                    } catch (UniqueConstraintViolationException) {
                        // Someone registered this person after the dry run; record it instead of failing the batch.
                        DB::table('member_import_rows')->where('id', $row->id)->update(['errors' => json_encode([__('member-import.errors.duplicate_existing')], JSON_UNESCAPED_UNICODE)]);
                    }
                }
            }
            DB::table('member_import_batches')->where('id', $batchId)->update([
                'approved' => $approved, 'reviewed_by' => $actor->id, 'decision_reference' => $decision, 'reviewed_at' => now(), 'created_count' => $created,
            ]);

            return $created;
        });
    }

    /** @return list<array<string, string>> */
    private function parse(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $lines = preg_split('/\R/', trim($contents)) ?: [];
        if (count($lines) < 2 || count($lines) > 2001) {
            throw new InvalidArgumentException('The file needs a header row and between 1 and 2000 member rows.');
        }
        $header = array_map(fn (?string $value): string => strtolower(trim((string) $value)), str_getcsv((string) array_shift($lines)));
        if (array_diff(['name_bn', 'mobile', 'date_of_birth', 'national_id'], $header) !== []) {
            throw new InvalidArgumentException('The header must include name_bn, mobile, date_of_birth and national_id.');
        }
        $records = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line);
            $record = [];
            foreach ($header as $position => $column) {
                if (in_array($column, self::COLUMNS, true)) {
                    $record[$column] = trim((string) ($values[$position] ?? ''));
                }
            }
            $records[] = $record;
        }

        return $records;
    }

    /**
     * @param  array<string, string>  $record
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function validate(Society $society, array $record): array
    {
        foreach (['mobile', 'date_of_birth', 'national_id'] as $field) {
            $record[$field] = strtr($record[$field] ?? '', self::DIGITS);
        }
        $identifier = LoginIdentifier::parse($record['mobile']);
        if ($identifier !== null && $identifier['column'] === 'mobile') {
            $record['mobile'] = $identifier['value'];
        }
        $validator = Validator::make($record, [
            'name_bn' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'mobile' => ['required', 'regex:/^01[0-9]{9}$/D'],
            'date_of_birth' => ['required', 'date_format:Y-m-d', 'before:today'],
            'national_id' => ['required', 'regex:/^(?:[0-9]{10}|[0-9]{13}|[0-9]{17})$/D'],
            'father_name' => ['nullable', 'string', 'max:255'], 'mother_name' => ['nullable', 'string', 'max:255'],
            'spouse_name' => ['nullable', 'string', 'max:255'], 'occupation' => ['nullable', 'string', 'max:120'],
            'present_address' => ['nullable', 'string', 'max:500'], 'permanent_address' => ['nullable', 'string', 'max:500'],
        ]);
        $errors = array_values(array_map(fn (array $messages): string => (string) $messages[0], $validator->errors()->toArray()));
        $nidValid = ! $validator->errors()->has('national_id');
        $digest = $nidValid ? hash_hmac('sha256', 'membership-nid|'.$society->id.'|'.$record['national_id'], config()->string('app.key')) : null;
        if ($digest !== null && DB::table('membership_applications')->where('society_id', $society->id)->where('national_id_digest', $digest)->exists()) {
            $errors[] = __('member-import.errors.duplicate_existing');
        }
        $details = array_filter(array_intersect_key($record, array_flip(['father_name', 'mother_name', 'spouse_name', 'occupation', 'present_address', 'permanent_address'])),
            fn (string $value): bool => $value !== '');

        return [[
            'name_bn' => $record['name_bn'] !== '' ? mb_substr($record['name_bn'], 0, 255) : null,
            'name_en' => ($record['name_en'] ?? '') !== '' ? mb_substr($record['name_en'], 0, 255) : null,
            'mobile' => preg_match('/^01[0-9]{9}$/D', $record['mobile']) ? $record['mobile'] : null,
            'date_of_birth' => $validator->errors()->has('date_of_birth') ? null : $record['date_of_birth'],
            'national_id' => $nidValid ? Crypt::encryptString($record['national_id']) : null,
            'national_id_digest' => $digest,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ], $errors];
    }

    private function authorize(User $actor, string $permission): void
    {
        if ($actor->isSuspended() || $actor->must_change_password || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException;
        }
    }
}
