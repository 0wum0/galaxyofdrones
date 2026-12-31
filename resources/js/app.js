import Vue from 'vue';
import VueRouter from 'vue-router';
import BugReport from './app/BugReport';
import AdConsent from './app/AdConsent';
import PlayGames from './app/PlayGames';
import Advice from './app/Advice';
import Alliance from './app/Alliance';
import PictureChooser from './app/Picture';
import WatchAlert from './app/WatchAlert';
import Announcement from './app/Announcement';
import Away from './app/Away';
import BattleShare from './app/BattleShare';
import BattleView from './app/BattleView';
import Beauty from './app/Beauty';
import Bookmark from './app/Bookmark';
import Celebration from './app/Celebration';
import Chat from './app/Chat';
import Construction from './app/Construction';
import Demolish from './app/Demolish';
import Enemy from './app/Enemy';
import Contract from './app/Contract';
import Discovery from './app/Discovery';
import Espionage from './app/Espionage';
import Fleet from './app/Fleet';
import Campaign from './app/Campaign';
import Faq from './app/Faq';
import Forum from './app/Forum';
import Helpdesk from './app/Helpdesk';
import HouseAd from './app/HouseAd';
import Lexicon from './app/Lexicon';
import Market from './app/Market';
import Filters from './app/Filters';
import Mailbox from './app/Mailbox';
import Message from './app/Message';
import Monitor from './app/Monitor';
import Mothership from './app/Mothership';
import Move from './app/Move';
import Navigation from './app/Navigation';
import News from './app/News';
import NewsTicker from './app/NewsTicker';
import Planet from './app/Planet';
import Pass from './app/Pass';
import Player from './app/Player';
import PlayerNotes from './app/PlayerNotes';
import Popover from './app/Popover';
import Profile from './app/Profile';
import ProgressNotes from './app/ProgressNotes';
import PushHint from './app/PushHint';
import Referral from './app/Referral';
import Report from './app/Report';
import Routing from './app/Routing';
import Season from './app/Season';
import SeasonBar from './app/SeasonBar';
import Setting from './app/Setting';
import Shop from './app/Shop';
import Sidebar from './app/Sidebar';
import Officers from './app/Officers';
import Skins from './app/Skins';
import Visit from './app/Visit';
import PlanetStyle from './app/PlanetStyle';
import Postcard from './app/Postcard';
import Star from './app/Star';
import PlanetPicker from './app/PlanetPicker.vue';
import Starmap from './app/Starmap.vue';
import Surface from './app/Surface.vue';
import GalaxyEvent from './app/GalaxyEvent';
import DailyReward from './app/DailyReward';
import Task from './app/Task';
import Territory from './app/Territory';
import Tournament from './app/Tournament';
import TournamentNote from './app/TournamentNote';
import Trophy from './app/Trophy';
import CommanderPicker from './app/CommanderPicker';
import Commanders from './app/Commanders';
import Empire from './app/Empire';
import Fleets from './app/Fleets';
import Friends from './app/Friends';
import Guide from './app/Guide';
import Tutorial from './app/Tutorial';
import TutorialPopup from './app/TutorialPopup';
import UnitProgress from './app/UnitProgress';
import Unlocks from './app/Unlocks';
import Upgrade from './app/Upgrade';
import UpgradeAll from './app/UpgradeAll';

/**
 * First we will load all of this project's JavaScript dependencies which
 * includes Vue and other libraries. It is a great starting point when
 * building robust, powerful web applications using Vue and Laravel.
 */

require('./bootstrap');

/**
 * Next, we will create a fresh Vue application instance and attach it to
 * the page. Then, you may begin adding components to this application
 * or customize the JavaScript scaffolding to fit your unique needs.
 */

Vue.filter('bracket', Filters.bracket);
Vue.filter('compact', Filters.compact);
Vue.filter('fromNow', Filters.fromNow);
Vue.filter('item', Filters.item);
Vue.filter('number', Filters.number);
Vue.filter('percent', Filters.percent);
Vue.filter('sign', Filters.sign);
Vue.filter('timer', Filters.timer);

Vue.directive('popover', Popover);

Vue.use(VueRouter);

const router = new VueRouter({
    mode: 'history',

    routes: [
        {
            path: '/starmap',
            name: 'starmap',
            component: Starmap,
            props: true
        },
        {
            path: '/',
            name: 'home',
            component: Surface,
            props: true
        }
    ]
});

// The windows which send a fleet all use it.
Vue.component('commander-picker', CommanderPicker);
Vue.component('planet-picker', PlanetPicker);
Vue.component('pass', Pass);
Vue.component('territory', Territory);
Vue.component('officers', Officers);
Vue.component('skins', Skins);
Vue.component('visit', Visit);
Vue.component('planet-style', PlanetStyle);
Vue.component('postcard', Postcard);
Vue.component('chat', Chat);
Vue.component('ad-consent', AdConsent);
Vue.component('play-games', PlayGames);

const app = new Vue({
    router,

    components: {
        Advice,
        Alliance,
        PictureChooser,
        WatchAlert,
        Announcement,
        Away,
        BattleShare,
        BattleView,
        Beauty,
        Bookmark,
        Celebration,
        Construction,
        Demolish,
        Discovery,
        Enemy,
        Espionage,
        Faq,
        Forum,
        Helpdesk,
        HouseAd,
        Contract,
        Fleet,
        Campaign,
        Lexicon,
        Market,
        Mailbox,
        Message,
        Monitor,
        Mothership,
        Move,
        Navigation,
        News,
        NewsTicker,
        Planet,
        Player,
        PlayerNotes,
        Profile,
        ProgressNotes,
        PushHint,
        BugReport,
        Commanders,
        Empire,
        Fleets,
        Friends,
        Referral,
        Report,
        Season,
        SeasonBar,
        Setting,
        Shop,
        Sidebar,
        Star,
        GalaxyEvent,
        DailyReward,
        Task,
        Tournament,
        TournamentNote,
        Trophy,
        Guide,
        Tutorial,
        TutorialPopup,
        UnitProgress,
        Unlocks,
        Upgrade,
        UpgradeAll
    },

    mixins: [
        Routing
    ]
}).$mount('#app');
