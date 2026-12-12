@if ($items->isNotEmpty())
    <ul{!! filled($class) ? ' class="'.e($class).'"' : '' !!}>
        @include('frontend-menu::components.menu-items', ['items' => $items])
    </ul>
@endif
