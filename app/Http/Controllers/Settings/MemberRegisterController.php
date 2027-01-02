<?php

namespace App\Http\Controllers\Settings;

use App\Auth\LoginIdentifier;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Society;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MemberRegisterController extends Controller
{
    public function index(Request $request): Response
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['approved', 'active'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
        ]);
        $search = trim($data['q'] ?? '');
        $collecting = $request->routeIs('collect-payment');
        $status = $collecting ? 'active' : ($data['status'] ?? '');
        $sort = $data['sort'] ?? 'newest';
        $societyId = Society::query()->where('code', 'kalinagar')->firstOrFail()->id;
        $query = Member::query()->where('society_id', $societyId)->with('application:id,name_bn,name_en,mobile');

        if ($search !== '') {
            $identifier = LoginIdentifier::parse($search);
            $identifierSearch = $identifier !== null ? $identifier['value'] : $search;
            $namePattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $identifierPattern = strtr($identifierSearch, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($matches) => $matches
                ->whereRaw("member_number LIKE ? ESCAPE '!'", [$identifierPattern])
                ->orWhereHas('application', fn ($application) => $application
                    ->whereRaw("name_bn LIKE ? ESCAPE '!'", [$namePattern])
                    ->orWhereRaw("name_en LIKE ? ESCAPE '!'", [$namePattern])
                    ->orWhereRaw("mobile LIKE ? ESCAPE '!'", [$identifierPattern])));
        }

        return Inertia::render('membership/register', [
            'copy' => __('member-register'),
            'search' => $search,
            'status' => $status,
            'sort' => $sort,
            'collecting' => $collecting,
            'members' => $query->when($status !== '', fn ($builder) => $builder->where('status', $status))
                ->orderBy('id', $sort === 'oldest' ? 'asc' : 'desc')
                ->cursorPaginate(20, ['id', 'membership_application_id', 'member_number', 'status'])
                ->appends(['q' => $search, 'status' => $status, 'sort' => $sort])
                ->through(fn (Member $member) => [
                    'id' => $member->getKey(),
                    'number' => $member->member_number,
                    'status' => $member->status,
                    'nameBn' => $member->application?->name_bn,
                    'nameEn' => $member->application?->name_en,
                    'mobile' => $member->application?->mobile,
                ]),
        ]);
    }
}
