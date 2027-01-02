/**
 * The order of the pictures in the images.
 */
export const MONUMENTS = ['statue', 'obelisk', 'fountain', 'guardian', 'crystal', 'globe'];
export const EPICS = ['phoenix', 'dragon', 'portal', 'singularity', 'orrery'];
export const WORLDS = [1, 2, 3, 4, 5, 6, 7].map(id => `world-${id}`);
export const FLAGS = ['star', 'sun', 'skull', 'rocket', 'dragon', 'crown'];

/**
 * The things of the team have their own files, they are not in the apps.
 */
export const TEAM = ['owner', 'admin', 'moderator'].map(rank => `team-${rank}`);

export const teamFile = (slot, type) => `team/${slot}-${type.substr(5)}`;
