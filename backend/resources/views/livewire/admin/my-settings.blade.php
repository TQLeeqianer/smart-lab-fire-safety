<div class="my-settings" lang="{{ $language }}">
    <a wire:navigate class="my-settings__back" href="{{ route($user->adminHomeRoute()) }}"><i data-lucide="chevron-left" aria-hidden="true"></i>{{ $t['back'] }}</a>
    <h1>{{ $t['title'] }}</h1>

    <section class="my-settings__card" aria-labelledby="my-settings-profile">
        <h2 id="my-settings-profile">{{ $t['profile'] }}</h2>
        <div class="my-settings__person">
            <span aria-hidden="true">{{ mb_strtoupper(mb_substr($user->full_name ?: $user->name, 0, 1)) }}</span>
            <div><b>{{ $user->full_name ?: $user->name }}</b>@if($role)<small>{{ $role }}</small>@endif</div>
        </div>
        @if($editing)
            <form wire:submit="save">
                <label>{{ $t['phone'] }}<input wire:model="phoneNumber" type="tel" autocomplete="tel">@error('phoneNumber')<small role="alert">{{ $message }}</small>@enderror</label>
                <label>{{ $t['contact_name'] }}<input wire:model="emergencyContactName" type="text" autocomplete="off">@error('emergencyContactName')<small role="alert">{{ $message }}</small>@enderror</label>
                <label>{{ $t['contact_phone'] }}<input wire:model="emergencyContactPhone" type="tel" autocomplete="off">@error('emergencyContactPhone')<small role="alert">{{ $message }}</small>@enderror</label>
                <p class="my-settings__hint">{{ $t['contact_hint'] }}</p>
                <button type="submit" class="my-settings__row is-main">{{ $t['save'] }}</button>
                <button type="button" class="my-settings__row" wire:click="cancel">{{ $t['cancel'] }}</button>
            </form>
        @else
            <dl>
                @foreach($details as $key => $value)
                    <div wire:key="detail-{{ $key }}"><dt>{{ $t[$key] }}</dt><dd @class(['is-empty' => blank($value)])>{{ $value ?: $t['not_set'] }}</dd></div>
                @endforeach
            </dl>
            @if($saved)<p class="my-settings__saved" role="status">{{ $t['saved'] }}</p>@endif
            <button type="button" class="my-settings__row" wire:click="edit"><i data-lucide="pencil" aria-hidden="true"></i><span>{{ $t['edit'] }}</span></button>
        @endif
    </section>

    <section class="my-settings__card" aria-labelledby="my-settings-language">
        <h2 id="my-settings-language">{{ $t['language'] }}</h2>
        <p class="my-settings__hint">{{ $t['language_hint'] }}</p>
        <div class="my-settings__languages" role="radiogroup" aria-labelledby="my-settings-language">
            @foreach($languages as $code => $name)
                <button type="button" role="radio" class="my-settings__row" wire:key="language-{{ $code }}" wire:click="setLanguage('{{ $code }}')" aria-checked="{{ $language === $code ? 'true' : 'false' }}" lang="{{ $code }}"><span>{{ $name }}</span>@if($language === $code)<i data-lucide="check" aria-hidden="true"></i>@endif</button>
            @endforeach
        </div>
    </section>

    <section class="my-settings__card" aria-labelledby="my-settings-account">
        <h2 id="my-settings-account">{{ $t['account'] }}</h2>
        <a wire:navigate class="my-settings__row" href="{{ route('admin.profile') }}"><i data-lucide="key-round" aria-hidden="true"></i><span>{{ $t['password'] }}<small>{{ $t['password_hint'] }}</small></span><i data-lucide="chevron-right" aria-hidden="true"></i></a>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="my-settings__row is-out"><i data-lucide="log-out" aria-hidden="true"></i><span>{{ $t['sign_out'] }}</span></button>
        </form>
    </section>
</div>
