@component('mail::message', ['brand' => $product === 'MART' ? 'MART' : null])


    {!! (new Parsedown)->text($text) !!} <br>
    {{url('setpassword')."?token=".($user->password_token ? $user->password_token : '')."&email=".$user->email}}
    <br>
    @component('mail::button', ['url' => url('password/set')."?token=".($user->password_token ? $user->password_token : '')."&email=".$user->email, 'color' => 'success'])
        {{ $product === 'MART' ? __('Set MART Password') : __('Set Metag Password') }}
    @endcomponent
    <br>
    <br>
    <br>
    @if ($product === 'MART')
    {{ __('Thanks,') }}<br>
    {{ __('MART Team') }}
    @else
    {{__('Thanks,
    Metag Team')}}
    @endif


@endcomponent
