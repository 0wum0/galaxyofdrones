<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Configuration File
    |--------------------------------------------------------------------------
    |
    | The values which are changed in the admin panel. They override the values
    | of the ".env" file and of this file.
    |
    */

    'config_file' => env('GAME_CONFIG_FILE', storage_path('app/game-config.json')),

    /*
    |--------------------------------------------------------------------------
    | Admin Timezone
    |--------------------------------------------------------------------------
    |
    | The dates of the admin panel are shown in this timezone.
    |
    */

    'admin_timezone' => env('APP_ADMIN_TIMEZONE', 'Europe/Berlin'),

    /*
    |--------------------------------------------------------------------------
    | Rules
    |--------------------------------------------------------------------------
    |
    | The rules of the game. The times are in seconds.
    |
    */

    'user' => [
        'start_energy' => 1000,
        'start_solarion' => 0,
        'level_factor' => 0.04,
        'capital_change_cooldown' => 86400,
    ],

    // Where the new players start: the distance to other players, and the share
    // and distance of those who get a neighbor. The edge is a share of the galaxy.
    'start' => [
        'gap' => 1200,
        'neighbor_chance' => 50,
        'neighbor_distance' => 6000,
        'edge' => 0.85,
    ],

    'planet' => [
        'settler_count' => 1,
        'penalty_step' => 4096,
        'penalty_rate' => 0.5,
    ],

    'movement' => [
        'time_offset' => 500,
    ],

    'upgrade' => [
        'solarion_count' => 1,
    ],

    'shield' => [
        'solarion_count' => 1,
        'expiration_time' => 21600,
        'start_expiration_time' => 604800,
    ],

    'mission' => [
        'min_capacity' => 0.2,
        'max_capacity' => 0.4,
        'energy_bonus' => 4.0,
        'experience_bonus' => 2.0,
        'expiration_time' => 259200,
    ],

    'expedition' => [
        'min_supply' => 0.01,
        'max_supply' => 0.03,
        'solarion_count' => 1,
        'experience_bonus' => 2.0,
        'expiration_time' => 259200,
    ],

    'bot' => [
        'is_enabled' => true,
        'is_visible' => true,
        'can_attack' => true,
        'can_reply' => true,
        'interval' => 900,
        'attack_cooldown' => 86400,
        'can_join_alliance' => true,
        'can_fight_boss' => true,
        'can_trade' => true,
    ],

    'task' => [
        'is_tutorial_enabled' => true,
        'is_enabled' => true,
        'is_achievement_enabled' => true,
        'is_reminder_enabled' => true,
        'reminder_hour' => 18,
        'reward_factor' => 1.0,
    ],

    'story' => [
        'is_enabled' => false,
        'model' => 'claude-opus-5-6',
        'daily_limit' => 50,
        'api_key' => null,
        'groq_model' => 'openai/gpt-oss-120b',
        'groq_key' => null,
        'cloudflare_model' => '@cf/openai/gpt-oss-120b',
        'cloudflare_account' => null,
        'cloudflare_key' => null,
        'openrouter_model' => 'z-ai/glm-5.3:free',
        'openrouter_key' => null,
    ],
    'speedup' => [
        'is_enabled' => true,
        'seconds' => 3600,
        'cost' => 1,
    ],
    'ads' => [
        // The ads of our own from the admin panel.
        'house_enabled' => true,
        // So many of 100 ads are our own if Google has ads, too.
        'house_percent' => 50,
        'is_enabled' => false,
        'client' => '',
        'is_test' => false,
        // The ads of AdMob inside the Android app. Only the administrator sees tests.
        'app_enabled' => true,
        'app_is_test' => true,
        'app_id' => '',
        'app_unit' => '',
        // The same for iPhone and iPad.
        'ios_enabled' => true,
        'ios_is_test' => true,
        'ios_id' => '',
        'ios_unit' => '',
        'reward' => 1,
        'daily_limit' => 10,
    ],
    'shop' => [
        'is_enabled' => false,
        'tax' => '',
        'monthly_limit' => 100,
        'handful_solarion' => 10,
        'handful_price' => 1.99,
        'pouch_solarion' => 28,
        'pouch_price' => 4.99,
        'crate_solarion' => 62,
        'crate_price' => 9.99,
        'vault_solarion' => 135,
        'vault_price' => 19.99,
        'treasure_solarion' => 375,
        'treasure_price' => 49.99,
        'stripe_secret' => '',
        'stripe_webhook_secret' => '',
        'paypal_client' => '',
        'paypal_secret' => '',
        'paypal_webhook' => '',
        'paypal_is_test' => false,
    ],
    'legal' => [
        'name' => '',
        'street' => '',
        'city' => '',
        'country' => 'Deutschland',
        'email' => '',
        'phone' => '',
        'imprint_text' => '',
        'privacy_text' => '',
    ],
    'backup' => [
        'is_enabled' => true,
        'hour' => 4,
        'keep_days' => 7,
        'directory' => env('GAME_BACKUP_DIRECTORY', storage_path('app/backups')),
    ],
    'referral' => [
        'is_enabled' => true,
        'gift_energy' => 1000,
        'gift_solarion' => 2,
        'reward_factor' => 1.0,
        'limit' => 25,
    ],
    'forecast' => [
        'is_enabled' => true,
        'max_hours' => 48,
        'uncertainty' => 25,
    ],
    'campaign' => [
        'is_enabled' => true,
        'strength_factor' => 1.0,
        'reward_factor' => 1.0,
        'boss_lifetime' => 259200,
    ],
    'vacation' => [
        'is_enabled' => true,
        'min_days' => 2,
        'max_days' => 30,
        'pause_days' => 7,
    ],
    'war' => [
        'is_enabled' => true,
        'warning_hours' => 24,
        'days' => 5,
        'pause_days' => 3,
        'max_factor' => 3,
        'loot_rate' => 10,
        'loot_max' => 2000,
        'reward_factor' => 1,
    ],
    'share' => [
        'is_enabled' => true,
    ],
    'statistic' => [
        'is_enabled' => true,
    ],
    'android' => [
        // Show the page with the download to everybody.
        'is_enabled' => false,
        'folder' => public_path('download'),
        // The key of the app, so its links open directly in it.
        'package' => 'eu.galaxyofdrones.app',
        'fingerprint' => env('GAME_ANDROID_FINGERPRINT', 'DB:87:BA:87:27:7D:3D:53:38:7D:4A:6C:86:AF:44:EC:40:5D:75:78:62:42:1B:FF:3A:7A:98:F4:48:59:F4:74'),
    ],
    'play' => [
        // The key of the server for the purchases, a JSON file of Google.
        'service_account' => '',
        // Google Play signs the app with its own key.
        'fingerprint' => '',
        // The resources of Play Games with the numbers of the achievements.
        'games_ids' => '',
    ],
    'apple' => [
        'bundle' => 'eu.galaxyofdrones.app',
        // The number of the developer account opens the purchases and the links.
        'team' => '',
        // The number of the app in the App Store.
        'app_id' => '',
        // Testers and the people who check the app at Apple do not pay.
        'is_sandbox' => true,
        'push_key_id' => '',
        'push_key' => '',
    ],
    'push' => [
        'is_enabled' => true,
        'key_file' => env('GAME_PUSH_KEY_FILE', storage_path('app/push-keys.json')),
    ],
    'announcement' => [
        // The mail server only accepts some mails.
        'mail_minute' => 5,
        'mail_day' => 100,
    ],

    // The players of the old address have to log in again.
    'moved' => [
        'host' => 'galaxyofdrones.eu',
        'until' => '2027-02-15',
    ],

    'news' => [
        'is_enabled' => true,
        'is_public' => true,
        'min_losses' => 50,
        'keep_days' => 60,
        'is_discord_enabled' => false,
        'discord_url' => null,
    ],

    'technology' => [
        'is_enabled' => true,
        'cost_factor' => 1.0,
        'time_factor' => 1.0,
        'path_level' => 10,
        'change_cost' => 10,
    ],

    'event' => [
        'is_enabled' => true,
        'interval' => 172800,
        'duration' => 86400,
        'bonus' => 50,
        // The eclipse is rare, so it has its own calendar. Zero turns it off.
        'eclipse_days' => 14,
        'eclipse_duration' => 21600,
        'eclipse_bonus' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pictures and watch
    |--------------------------------------------------------------------------
    |
    | Players can have an own picture and alliances an own logo. The watch
    | collects signs of cheating and tells the team, it never blocks anybody.
    |
    */

    'picture' => [
        'can_upload' => true,
    ],

    'watch' => [
        'is_enabled' => true,
        // The points after which the team gets a message.
        'limit' => 60,
        // So many actions in 20 seconds are too fast for a human.
        'max_actions' => 40,
        // So many hours with actions in one day are not possible without help.
        'max_hours' => 21,
        // The energy one member can give another one in a week without a sign.
        'gift_limit' => 100000,
    ],

    'alliance' => [
        'cost' => 2500,
        'member_limit' => 30,
        'can_help' => true,
        // Energy as a gift. The limits stop players with a second account.
        'can_send_energy' => true,
        'trust_hours' => 24,
        'energy_per_level' => 1000,
        // Fleets which protect the planets of other members.
        'can_station' => true,
        'station_limit' => 10,
        'can_shield' => true,
        // The whole alliance defends itself better for some hours.
        'alert_cost' => 1000,
        'alert_bonus' => 15,
        'alert_hours' => 12,
    ],

    'enemy' => [
        'is_pirate_enabled' => true,
        'pirate_interval' => 14400,
        'pirate_limit' => 2,
        'pirate_lifetime' => 86400,
        'is_boss_enabled' => true,
        'boss_cooldown' => 86400,
        'boss_lifetime' => 172800,
        'strength_factor' => 1.0,
        'reward_factor' => 1.0,
    ],

    'market' => [
        'is_enabled' => true,
        'fee' => 0.05,
        'min_factor' => 0.5,
        'max_factor' => 5.0,
        'offer_limit' => 10,
        'lifetime' => 259200,
        'has_delivery' => true,
        'max_delivery_time' => 14400,
    ],

    'contract' => [
        'is_enabled' => true,
        'limit' => 5,
        'lifetime' => 259200,
        'scout_min' => 100,
        'scout_max' => 20000,
        'bounty_max' => 2000,
        'escort_min' => 100,
        'escort_max' => 50000,
    ],

    // Several players attack a planet together.
    'group' => [
        'is_enabled' => true,
        // The fleets which can join an attack.
        'limit' => 10,
        // The seconds an attack waits for slower fleets.
        'wait' => 900,
    ],

    'convoy' => [
        'is_enabled' => true,
        'loot_share' => 50,
    ],

    'sensor' => [
        'is_enabled' => true,
        'base_range' => 1000,
        'level_range' => 500,
        'drone_range' => 100,
        'max_drones' => 20,
    ],

    'megastructure' => [
        'is_enabled' => true,
        'cost_factor' => 1.0,
        'has_sieges' => true,
        'defense' => 2000,
        'siege_damage' => 50,
        'loot_share' => 5,
        'protection' => 28800,
    ],

    'moon' => [
        'is_enabled' => true,
        // The destroyed energy for one percent.
        'chance_value' => 2500,
        'max_chance' => 25,
        'max_per_player' => 3,
        'defense' => 500,
        'cost_factor' => 1.0,
        'protection' => 43200,
    ],

    'invasion' => [
        'is_enabled' => true,
        'interval' => 345600,
        'duration' => 172800,
        'nest_count' => 2,
        'blueprint_chance' => 30,
        'mining_penalty' => 15,
        'reward_factor' => 1.0,
    ],
    'design' => [
        'is_enabled' => true,
        'cost' => 2000,
        'cooldown' => 21600,
    ],
    'espionage' => [
        'is_enabled' => true,
        'cost' => 1500,
        'max_count' => 5,
        'interval' => 10800,
        'duration' => 259200,
        'check_cost' => 500,
        'sweep_cost' => 300,
        'sweep_cooldown' => 3600,
    ],
    'friend' => [
        'is_enabled' => true,
        'limit' => 50,
        // The friends can help each other like the members of an alliance.
        'can_help' => true,
        'has_gifts' => true,
        // The energy for every level of the player.
        'gift_energy' => 100,
        'gift_limit' => 20,
    ],
    'seo' => [
        // The code which Google asks for to prove who owns the website.
        'google' => null,
    ],
    'chat' => [
        'is_enabled' => true,
        'keep_days' => 30,
        // The translations of one day for all players together.
        'translation_limit' => 500,
    ],
    'masterwork' => [
        'is_enabled' => true,
        // Every star, in percent.
        'bonus' => 4,
        'cost_factor' => 1.0,
    ],
    // The repair docks and the research academies, in percent for all together.
    'support' => [
        'repair_limit' => 40,
        'research_limit' => 30,
    ],
    'focus' => [
        'is_enabled' => true,
        // The energy for the first planet, the second one costs the double and so on.
        'cost' => 25000,
        // The days before it can be changed.
        'days' => 3,
        // In percent.
        'defense' => 25,
        'storage' => 25,
        'mining' => 10,
        'trade_time' => 20,
        'energy' => 10,
        // The time of the research for every planet and all together.
        'research' => 4,
        'research_limit' => 20,
    ],
    // A look at the surface of other players.
    'visit' => [
        'is_enabled' => true,
    ],
    'beauty' => [
        'is_enabled' => true,
        // The hearts which everybody can give in one week.
        'hearts' => 5,
        'reward_factor' => 1.0,
    ],
    'decor' => [
        'is_enabled' => true,
        'price_factor' => 1.0,
    ],
    'officer' => [
        'is_enabled' => true,
        'price_factor' => 1.0,
        // Everybody can try each officer for one day.
        'has_trial' => true,
        // The minutes between two rounds.
        'interval' => 15,
    ],
    'skin' => [
        'is_enabled' => true,
        'price_factor' => 1.0,
    ],
    'return' => [
        'is_enabled' => true,
        // The days of absence before the messages.
        'first_days' => 4,
        'second_days' => 14,
        // For the first message, the second one brings the double.
        'solarion' => 2,
    ],
    'titan' => [
        'is_enabled' => true,
        // 0 is Sunday, 6 is Saturday. The hour belongs to the timezone of the admin.
        'day' => 6,
        'hour' => 20,
        // In minutes.
        'duration' => 120,
        'strength_factor' => 1.0,
        'reward_factor' => 1.0,
    ],
    'territory' => [
        'is_enabled' => true,
        // The bonus in percent for the mines and the refineries.
        'bonus' => 5,
        // The points which an alliance needs at least.
        'minimum' => 3,
    ],
    'pass' => [
        'is_enabled' => true,
        'days' => 42,
        // The golden row in Solarion.
        'price' => 30,
        'stage_points' => 350,
    ],
    'commander' => [
        'is_enabled' => true,
        'trace_factor' => 1.0,
        // The time after the loss of the whole fleet.
        'rest_hours' => 2,
    ],
    'tournament' => [
        'is_enabled' => true,
        'reward_factor' => 1.0,
    ],

    'season' => [
        'is_enabled' => true,
        'speed' => 4,
        'duration' => 1209600,
        'pause' => 259200,
        'size' => 10,
        'bot_count' => 12,
        'artifact_after' => 60,
        'hold_time' => 86400,
        'reward_factor' => 1.0,
    ],
    'council' => [
        'is_enabled' => true,
        'min_members' => 2,
        'voting_time' => 172800,
        'law_time' => 432000,
        'core_radius' => 2000,
    ],
    'discovery' => [
        'is_enabled' => true,
        'world_bonus' => 10,
        'sector_bonus' => 25,
        'nebula_penalty' => 25,
        'wormhole_count' => 2,
        'wormhole_interval' => 21600,
        'wreck_interval' => 43200,
        'wreck_lifetime' => 172800,
        'wreck_min_value' => 5000,
        'wreck_share' => 10,
        'asteroid_count' => 2,
    ],

    'fairness' => [
        'protection_days' => 14,
        'protection_level' => 10,
        'level_ratio' => 2.0,
        'is_bounty_enabled' => true,
        'bounty_level' => 10,
        'bounty_ratio' => 1.5,
        'bounty_daily' => 100,
        'bounty_days' => 10,
        'is_upkeep_enabled' => true,
        'upkeep_free' => 5000,
        'upkeep_rate' => 0.05,
        'upkeep_max' => 0.5,
    ],

];
