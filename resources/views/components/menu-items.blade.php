@foreach ($items as $item)
    @php
        $children = \CWSPS154\FrontendMenu\View\Components\FrontendMenu::childrenOf($item);
        $isActive = $activeId !== null && $item->getKey() === $activeId;
        $liClass = trim(($isActive ? $activeClass : '').' '.(isset($trailIds[$item->getKey()]) ? $trailClass : ''));
    @endphp
    <li{!! $liClass !== '' ? ' class="'.e($liClass).'"' : '' !!}>
        <a href="{{ $hrefs[$item->getKey()] }}"{!! $item->target ? ' target="_blank" rel="noopener"' : '' !!}{!! $isActive ? ' aria-current="page"' : '' !!}>{{ $item->title }}</a>
        @if ($children->isNotEmpty())
            <ul>
                @include('frontend-menu::components.menu-items', ['items' => $children])
            </ul>
        @endif
    </li>
@endforeach
