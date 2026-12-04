{{-- One real-size sign to print (ISM-65, ISM-196): the dark squares as wide as the map says, on the code's colour. --}}
<section class="sign" data-code="{{ $row['anchor']->checkpoint_code }}">
    <div class="sign-qr" data-sign-qr="{{ $row['url'] }}" data-background="{{ $row['background'] }}" data-width-cm="{{ round($row['width_m'] * 100, 1) }}"></div>
    <p class="sign-code">{{ $row['anchor']->checkpoint_code }}</p>
    <p>{{ $row['label'] }}</p>
    <p class="sign-note">Printed at 100 %, the black square is {{ round($row['width_m'] * 100, 1) }} cm wide. Hang it upright on floor {{ $row['floor_code'] }}{{ $row['height_m'] === null ? '' : ' with its centre '.number_format($row['height_m'], 2).' m above the floor' }}, at the place and facing given in the map.</p>
</section>
