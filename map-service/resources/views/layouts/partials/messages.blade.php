@if (session('status'))
    <div class="flash" role="status" data-flash-toast>
        <div class="flash-body">{{ session('status') }}</div>
        <button type="button" class="flash-dismiss" aria-label="Dismiss message" data-dismiss-toast>&times;</button>
    </div>
@endif
@if ($errors->any())
    <div class="errors" role="alert" data-flash-toast>
        <div class="flash-body">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
        <button type="button" class="flash-dismiss" aria-label="Dismiss errors" data-dismiss-toast>&times;</button>
    </div>
@endif
