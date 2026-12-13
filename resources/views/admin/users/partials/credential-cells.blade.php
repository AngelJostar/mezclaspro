@php
    $canViewCredentials = $personUser && auth()->user()->can('usuarios');
    $credentials = $canViewCredentials ? \App\Support\PersonnelCredentialDisplay::forUser($personUser) : null;
    $menuAccess = app(\App\Services\MenuAccess::class);
    $canEditCredentials = $canViewCredentials && (!$menuAccess->managed(auth()->user())
        || $menuAccess->allows(auth()->user(), 'menu.capacitaciones.personal', 'edit')
        || $menuAccess->allows(auth()->user(), 'menu.users.roles', 'edit'));
@endphp
@foreach (['software' => ['username', 'password'], 'training' => ['training_username', 'training_password']] as $context => $fields)
    @foreach ($fields as $field)
        @php($isPassword = str_ends_with($field, 'password'))
        <td class="training-user-access-cell is-{{ $context }}" data-credential-cell="{{ $field }}">
            @if (!$personUser)
                <span class="training-empty-program">Sin acceso</span>
            @elseif ($canViewCredentials)
                @if ($isPassword)
                    <x-inline-user-credential-editor :user="$personUser" :field="$field" compact :editable="$canEditCredentials"
                        :display-value="$credentials[$context]['value']" :empty-label="$credentials[$context]['empty_label']" :empty-hint="$credentials[$context]['empty_hint']" />
                @else
                    <x-inline-user-credential-editor :user="$personUser" :field="$field" compact :editable="$canEditCredentials" />
                @endif
            @else
                <span class="training-restricted-value">{{ $isPassword ? 'Restringido' : ($personUser->{$field} ?: 'Sin usuario') }}</span>
            @endif
        </td>
    @endforeach
@endforeach
