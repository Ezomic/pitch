<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRightLeft,
    Clapperboard,
    Dumbbell,
    FlaskConical,
    Gamepad2,
    LayoutGrid,
    Library,
    Medal,
    Newspaper,
    Scale,
    Shirt,
    Sprout,
    Telescope,
    Trophy,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as careersIndex } from '@/routes/careers';
import { show as cupShow } from '@/routes/cup';
import { show as matchShow } from '@/routes/match';
import { index as newsIndex } from '@/routes/news';
import { show as playShow } from '@/routes/play';
import { index as scoutsIndex } from '@/routes/scouts';
import { show as seasonShow } from '@/routes/season';
import {
    compare as squadCompare,
    edit as squadEdit,
    whatIf as squadWhatIf,
} from '@/routes/squad';
import { index as trainingIndex } from '@/routes/training';
import { index as transfersIndex } from '@/routes/transfers';
import { index as youthIndex } from '@/routes/youth';
import type { NavItem } from '@/types';

const page = usePage();

const careerNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Careers',
        href: careersIndex(),
        icon: Library,
    },
];

const soloNavItems: NavItem[] = [
    {
        title: 'Squad',
        href: squadEdit(),
        icon: Shirt,
    },
    {
        title: 'Season',
        href: seasonShow(),
        icon: Trophy,
    },
    {
        title: 'Cup',
        href: cupShow(),
        icon: Medal,
    },
    {
        title: 'Transfers',
        href: transfersIndex(),
        icon: ArrowRightLeft,
    },
    {
        title: 'News',
        href: newsIndex(),
        icon: Newspaper,
    },
    {
        title: 'Scouting',
        href: scoutsIndex(),
        icon: Telescope,
    },
    {
        title: 'Academy',
        href: youthIndex(),
        icon: Sprout,
    },
    {
        title: 'Training',
        href: trainingIndex(),
        icon: Dumbbell,
    },
    {
        title: 'Match',
        href: matchShow(),
        icon: Clapperboard,
    },
    {
        title: 'Play',
        href: playShow(),
        icon: Gamepad2,
    },
];

const soloFooterNavItems: NavItem[] = [
    {
        title: 'Squad comparison',
        href: squadCompare(),
        icon: Scale,
    },
    {
        title: 'What if',
        href: squadWhatIf(),
        icon: FlaskConical,
    },
];

const mainNavItems = computed(() =>
    page.props.inLeague ? careerNavItems : [...careerNavItems, ...soloNavItems],
);

const footerNavItems = computed(() =>
    page.props.inLeague ? [] : soloFooterNavItems,
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
