{{-- A look in a frame of any size, the parameter is the name of the variable. --}}
<span class="skin-preview" :class="`is-${<?= $skin ?>.slot}`">
    <span v-if="<?= $skin ?>.slot === 'drone'" class="fleet-ship unit-5" :class="`skin-${<?= $skin ?>.type}`"></span>
    <span v-else-if="<?= $skin ?>.slot === 'planet'" class="skins-planet">
        <span class="item item-sm planet-3"></span>
        <i class="planet-skin" :class="`planet-skin-${<?= $skin ?>.type}`"></i>
    </span>
    <span v-else-if="<?= $skin ?>.slot === 'frame'" class="avatar-frame" :class="`frame-${<?= $skin ?>.type}`"><img src="{{ App\Game\NewsManager::image('avatar-pilot') }}" alt=""></span>
    <img v-else-if="<?= $skin ?>.slot === 'card'" class="skin-card" :src="<?= $skin ?>.image" alt="" loading="lazy">
    <span v-else class="skin-title"><i class="fas fa-medal"></i> <span v-text="<?= $skin ?>.name"></span></span>
</span>
