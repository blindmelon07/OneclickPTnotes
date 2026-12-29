<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route(auth()->user()->landingRoute()) }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @php($user = auth()->user())

            <flux:sidebar.nav>
                @unless ($user->isPageHidden(\App\Models\User::HIDE_DASHBOARD))
                    <flux:sidebar.group :heading="__('Platform')" class="grid">
                        <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                            {{ __('Dashboard') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endunless

                <flux:sidebar.group :heading="__('Patients')" class="grid">
                    <flux:sidebar.item icon="users" :href="route('patients.index')" :current="request()->routeIs('patients.*') || request()->routeIs('notes.show')" wire:navigate>
                        {{ __('Patients') }}
                    </flux:sidebar.item>
                    @unless ($user->isPageHidden(\App\Models\User::HIDE_CALENDAR))
                        <flux:sidebar.item icon="calendar-days" :href="route('calendar')" :current="request()->routeIs('calendar')" wire:navigate>
                            {{ __('Calendar') }}
                        </flux:sidebar.item>
                    @endunless
                    @unless ($user->isPageHidden(\App\Models\User::HIDE_DIRECTORIES))
                        <flux:sidebar.item icon="identification" :href="route('doctors.index')" :current="request()->routeIs('doctors.*')" wire:navigate>
                            {{ __('Doctors') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-office-2" :href="route('home-health-agencies.index')" :current="request()->routeIs('home-health-agencies.*')" wire:navigate>
                            {{ __('HHAs') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="banknotes" :href="route('insurance-companies.index')" :current="request()->routeIs('insurance-companies.*')" wire:navigate>
                            {{ __('Insurance') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="map-pin" :href="route('clinics.index')" :current="request()->routeIs('clinics.*')" wire:navigate>
                            {{ __('Clinics') }}
                        </flux:sidebar.item>
                    @endunless
                </flux:sidebar.group>

                @can('notes.manage')
                    <flux:sidebar.group :heading="__('Staging')" class="grid">
                        <flux:sidebar.item icon="clipboard-document-list" :href="route('staging-forms.index')" :current="request()->routeIs('staging-forms.*')" wire:navigate>
                            {{ __('Home Health Forms') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="document-text" :href="route('outpatient-forms.index')" :current="request()->routeIs('outpatient-forms.*')" wire:navigate>
                            {{ __('Outpatient Forms') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="clipboard-document-check" :href="route('plan-of-care-sheets.index')" :current="request()->routeIs('plan-of-care-sheets.*')" wire:navigate>
                            {{ __('Plan of Care') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('athletes.manage')
                    <flux:sidebar.group :heading="__('Athletes')" class="grid">
                        <flux:sidebar.item icon="user-group" :href="route('athletes.board')" :current="request()->routeIs('athletes.board')" wire:navigate>
                            {{ __('Training Board') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="trophy" :href="route('athletes.index')" :current="request()->routeIs('athletes.*') && ! request()->routeIs('athletes.board', 'athletes.coaches')" wire:navigate>
                            {{ __('Athletes') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="megaphone" :href="route('athletes.coaches')" :current="request()->routeIs('athletes.coaches')" wire:navigate>
                            {{ __('Coaches') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('invoices.manage')
                    <flux:sidebar.group :heading="__('Billing')" class="grid">
                        <flux:sidebar.item icon="document-currency-dollar" :href="route('invoices.index')" :current="request()->routeIs('invoices.*')" wire:navigate>
                            {{ __('Invoices') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                @can('users.view')
                    <flux:sidebar.group :heading="__('Authentication')" class="grid">
                        <flux:sidebar.item icon="shield-check" :href="route('admin.users')" :current="request()->routeIs('admin.*')" wire:navigate>
                            {{ __('Admin panel') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            <flux:sidebar.nav>
                <flux:sidebar.item icon="play-circle" :href="route('tutorial')" :current="request()->routeIs('tutorial')" wire:navigate>
                    {{ __('Tutorial') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
