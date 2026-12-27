<div class="nr-mod-tools">
    <input type="search" x-model.debounce.150ms="q" placeholder="Find a module, e.g. salary or rent" aria-label="Find a module">
    <div class="nr-seg" role="group" aria-label="Show">
        @foreach (['all' => 'All', 'on' => 'On', 'off' => 'Off'] as $k => $t)
            <button type="button" x-on:click="only = '{{ $k }}'; at = { ...$wire.data }" x-bind:class="only === '{{ $k }}' && 'is-on'" x-bind:aria-pressed="only === '{{ $k }}'">{{ $t }}</button>
        @endforeach
    </div>
    <p>Only developers see this page. A module that is off leaves the menu and the website, but its data stays and comes back when you switch it on.</p>
    <p x-show="! some(Object.keys(words))" x-cloak><b>No module found.</b></p>
</div>
