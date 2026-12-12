@php
    use QalamSections\Blocks\TeamBlock;
    use QalamSections\Section;
    $members = TeamBlock::members($c);
    $cols = (int) ($c['columns'] ?? 3);
    $cols = in_array($cols, [2, 3, 4], true) ? $cols : 3;
@endphp
@if ($members !== [])
<section {!! Section::wrapper($c, 'team') !!}>
    @if (filled($c['heading'] ?? null) || filled($c['intro'] ?? null))
        <div class="qs-head">
            @if (filled($c['heading'] ?? null))<h2>{{ $c['heading'] }}</h2>@endif
            @if (filled($c['intro'] ?? null))<p>{!! Section::text($c['intro']) !!}</p>@endif
        </div>
    @endif
    <ul class="qs-team qs-team-{{ $cols }}" role="list">
        @foreach ($members as $member)
            <li>
                <article class="qs-member">
                    <span class="qs-avatar"@unless ($member['photo']) aria-hidden="true"@endunless>@if ($member['photo'])<img src="{{ $member['photo'] }}" alt="{{ $member['name'] }}" loading="lazy" decoding="async">@else{{ $member['initials'] }}@endif</span>
                    <h3>{{ $member['name'] }}</h3>
                    @if ($member['role'] !== '')<p class="qs-member-role">{{ $member['role'] }}</p>@endif
                    @if ($member['bio'] !== '')<p class="qs-member-bio">{!! Section::text($member['bio']) !!}</p>@endif
                    @if ($member['links'] !== [])
                        <ul class="qs-links" role="list">
                            @foreach ($member['links'] as $link)<li><a href="{{ $link['url'] }}" aria-label="{{ $link['label'] }}: {{ $member['name'] }}" title="{{ $link['label'] }}"@if ($link['external']) target="_blank" rel="noopener noreferrer"@endif>{!! $link['icon'] !!}</a></li>@endforeach
                        </ul>
                    @endif
                </article>
            </li>
        @endforeach
    </ul>
</section>
@endif
