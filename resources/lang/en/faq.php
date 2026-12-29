<?php

/*
 * The help. Every answer is recorded, too: run "voice:texts" after a change,
 * see resources/voice/README.md.
 */
return [
    'title' => 'Help',
    'banner' => 'The whole game, explained in a very simple way. Choose a picture.',
    'search' => 'What are you looking for?',
    'nothing' => 'There is nothing about it here. Ask in the forum or write to the support.',
    'listen' => 'Read aloud',
    'stop' => 'Stop',
    'show' => 'Show me',
    'back' => 'All topics',
    'next' => 'Next',
    'more' => 'Any more questions?',
    'forum' => 'Ask in the forum',
    'support' => 'Support',
    'lexicon' => 'All values in the lexicon',

    'areas' => [
        'start' => [
            'title' => 'First steps',
            'intro' => 'You start with a planet of your own. Here you learn what to do first.',
            'items' => [
                ['What is the game about?', 'You develop your planet, build drones and take more planets. You can fight, trade, research or team up with others. You decide what to make of it.'],
                ['What do I do first?', 'Follow the introduction. It leads you through every step with an arrow and rewards you for it. First you build a mine, then a power plant.'],
                ['Does the game go on while I am away?', 'Yes. Mines dig, buildings are finished and fleets fly, even while you sleep. When you come back, a window shows you what has happened.'],
                ['Can somebody attack me right away?', 'No. At the beginning you are under newcomer protection. It ends when its time is up, when you reach a certain level or when you attack a player yourself.'],
                ['Where do I find everything?', 'The menu is on the left. From top to bottom: your planet, the star map, the mothership and many more places. At the top right you find your mailbox, the forum and the settings.'],
            ],
        ],
        'resources' => [
            'title' => 'Resources and energy',
            'intro' => 'Nothing works without energy. This is how you get enough of it.',
            'items' => [
                ['Where do I get resources?', 'Build a mine on a field with crystals. Every planet has its own resource. If you want others, you need more planets or the marketplace.'],
                ['Where do I get energy?', 'From the power plant. Tap on it and transmute your resources. Your buildings also make some energy on their own, and you get it for tasks and missions.'],
                ['What do I need energy for?', 'For almost everything: buildings, upgrades, drones and research. You see how much you have at the top right next to the lightning bolt.'],
                ['Why do I get no more resources?', 'Your storage is probably full. Transmute resources, send them to the mothership or build a bigger warehouse.'],
                ['What is Solarion?', 'Solarion is a rare, glowing crystal. With it you skip waiting time. You find it on stars, in missions and tasks or in the shop. You can reach everything in the game without buying anything.'],
            ],
        ],
        'buildings' => [
            'title' => 'Building and upgrading',
            'intro' => 'Every building has a job. And every level makes it stronger.',
            'items' => [
                ['How do I build something?', 'Tap on a free field on your planet. Choose a building and tap on Build. On the fields with crystals there are only mines.'],
                ['Why can I not build a building?', 'Many buildings need another one first. The lexicon tells you for every building what is missing. Sometimes you only need more energy, then wait a moment.'],
                ['Which building is the most important one?', 'The command center. The higher its level, the faster you build and the more energy you get. Always keep it well upgraded.'],
                ['Can I plan several upgrades?', 'Yes. In the window of a building you can put the next levels into the queue. They start on their own, and you only pay when they start.'],
                ['Is there a faster way?', 'Yes. A higher command center saves time with every construction. With Solarion you skip waiting time at once.'],
            ],
        ],
        'drones' => [
            'title' => 'Drones',
            'intro' => 'Drones are your hands in space. Every one can do something else.',
            'items' => [
                ['How do I get drones?', 'Build a drone factory. Tap on it, choose a drone and enter the number. You unlock new kinds in the laboratory of the mothership.'],
                ['Which drones are there?', 'Freighters carry resources. Scouts look at what is on other planets. Combat drones attack and defend. Settlers take new planets. Mining drones bring ore from asteroids.'],
                ['Why can I not build any more?', 'Either you need more energy, or your hangar is full. Upgrade the drone hangar and there is room again.'],
                ['Do many drones cost something?', 'Yes, very big fleets need energy all the time. A small or medium fleet is free.'],
                ['What is the drone workshop?', 'There you put modules into your drones, for example more cargo space or stronger weapons. That way you create your own model.'],
            ],
        ],
        'starmap' => [
            'title' => 'Star map and flights',
            'intro' => 'Here you see the galaxy and send your fleets.',
            'items' => [
                ['How do I use the map?', 'Tap on the satellite dish in the menu on the left. Move the map with your finger or the mouse. Tap on a planet and you see what you can do there.'],
                ['How do I send a fleet?', 'Tap on a planet and choose for example Scout, Attack or Occupy. Enter how many drones should fly and send them off.'],
                ['How long does a flight take?', 'It depends on the distance and on how fast your drones are. The slowest drone sets the pace. You see the arrival time before the start.'],
                ['What else can I discover there?', 'Asteroids with ore, wrecks with loot, secret caches and wormholes. Through a wormhole your fleets reach the other end much faster.'],
                ['Where do I see my fleets?', 'They fly as small symbols on the star map. Your radar tells you when they arrive.'],
            ],
        ],
        'planets' => [
            'title' => 'New planets',
            'intro' => 'Every planet makes your empire bigger and stronger.',
            'items' => [
                ['How do I get a second planet?', 'Research the settler in the laboratory of the mothership. Build it in your drone factory and send it to a free planet with Occupy on the star map.'],
                ['Why can I not occupy a planet?', 'Usually you need the settler, the research for the resource of the planet, or a shield protects it. The game tells you the reason when you tap on the planet.'],
                ['Can somebody take a planet from me?', 'Yes, but never your capital. Your mothership guards it. You protect the others with drones, towers and shields.'],
                ['How do I switch between my planets?', 'Open the menu on the left and choose the planet at the top. With the pencil next to it you give it a name of your own.'],
            ],
        ],
        'battle' => [
            'title' => 'Fighting',
            'intro' => 'Good plans win. Luck does not matter.',
            'items' => [
                ['How do I attack?', 'Scout the planet first. Then tap on Attack and choose your combat drones. The battle simulator tells you beforehand if you will win.'],
                ['Who wins a battle?', 'The game compares the attack of your fleet with the defense of the opponent. The higher number wins. The bigger your lead, the fewer drones you lose.'],
                ['What does a victory bring?', 'Your drones take resources with them, as many as they can carry. You also get experience.'],
                ['Why can I not attack some players?', 'Newcomers and much weaker players are protected. That keeps the game fair. Look for a target of your own strength, or fight against pirates.'],
                ['Can I watch the battle?', 'Yes. Open the battle reports in the mailbox and tap on Watch. There you can also share a battle with others.'],
            ],
        ],
        'defense' => [
            'title' => 'Protecting yourself',
            'intro' => 'This is how your planets stay safe, even at night.',
            'items' => [
                ['How do I defend my planet?', 'Build missile towers and shield generators, and leave drones with a high defense at home. Everything together counts when somebody attacks you.'],
                ['What is a shield?', 'A shield stops all attacks as long as it is active. You switch it on for one of your planets with Solarion.'],
                ['How do I know that somebody is coming?', 'The game warns you with a sign, a sound and, if you like, with a message to your phone. A good sensor tower shows you foreign fleets earlier.'],
                ['I am going on vacation. What now?', 'Switch on the vacation mode in the settings. Then nobody can attack you. In return everything on your planets stands still.'],
                ['What do I do if I have lost?', 'Do not give up! Your capital always belongs to you. Build new drones, strengthen your towers and ask your alliance for help.'],
            ],
        ],
        'espionage' => [
            'title' => 'Espionage',
            'intro' => 'Who knows more makes fewer mistakes. Have a look before you act.',
            'items' => [
                ['How do I scout somebody?', 'Tap on their planet on the star map and choose Scout. Send a few scouts. Afterwards the report arrives in your mailbox.'],
                ['Where do I find the reports?', 'In the mailbox under Espionage. They have a place of their own there and are no longer among the battle reports.'],
                ['Why do my scouts not come back?', 'The opponent has detected them. This happens if their detection is better. Send more or better scouts.'],
                ['What is a listening post?', 'A small hidden device on a foreign planet. It sends you reports regularly. Tick the box to hide a listening post when you scout.'],
                ['Can somebody scout me, too?', 'Yes. A high sensor tower and scouts of your own help against it. Under Espionage you can search your planets for foreign listening posts.'],
            ],
        ],
        'mothership' => [
            'title' => 'Mothership and research',
            'intro' => 'Your mothership is storage, laboratory and home in one.',
            'items' => [
                ['What do I do in the mothership?', 'You research new drones and resources, store cargo and complete missions. Tap on the rocket in the menu on the left.'],
                ['How do I bring something there?', 'With the trading post. Tap on it and send resources or drones to the mothership. For resources you need freighters.'],
                ['What are technologies?', 'Improvements for your whole empire, for example faster flights or stronger weapons. Only one research runs at a time.'],
                ['What are missions?', 'The mission center asks you for resources. If you deliver them in time, you get energy and experience. You find new missions in the mailbox.'],
                ['What are expeditions?', 'You send drones to a distant star. From there they bring Solarion and experience.'],
            ],
        ],
        'alliance' => [
            'title' => 'Alliances',
            'intro' => 'Alone you are good. Together you are really strong.',
            'items' => [
                ['What does an alliance bring me?', 'Members do not attack each other. You send each other resources and drones, talk in the chat and defeat big enemies together.'],
                ['How do I join one?', 'Tap on the sign with the people on the left. There you see all alliances and can join or apply. You can also found one yourself.'],
                ['What are space bosses?', 'Huge enemies which are too strong for one player. Attack together. The damage stays, and everybody gets their share of the reward.'],
                ['How do I send energy to somebody?', 'Open your alliance and tap on Help. Choose a member, enter the amount and tap on Give. The energy arrives at once. Everybody can only get a certain amount per day, and new members wait for one day first.'],
                ['I do not have enough energy. What now?', 'Ask your alliance for it. Under Help you write how much you need and what for. All members see your wish and can give you something.'],
                ['What is the alliance bank?', 'A shared pot full of energy. Everybody can pay in. Leaders and officers pass it on to members or build megastructures with it.'],
                ['How do I protect a friend?', 'Open your alliance and tap on Defense. Pick their planet and send a fleet there. Your drones stay there and fight along when somebody attacks. You can also give a shield as a gift.'],
                ['Do the drones still belong to me then?', 'Yes. You can call them back at any time. But drones which you lose in a battle are gone. If one of you leaves the alliance, the fleet flies home by itself.'],
                ['I am under attack! Who helps me?', 'In your alliance under Defense, tap on Call for help. All members get a message at once and see when the attack arrives.'],
                ['How do I attack together with friends?', 'Tap on Fleets in the menu on the left. If a friend or a member of your alliance is attacking something, tap on Join the attack there and choose your drones. All fleets arrive at the same time and fight together. The loot is shared.'],
                ['What is the red alert?', 'Leaders and officers start it when it gets serious. Then all planets of the alliance defend themselves better for some time. It is paid from the bank.'],
                ['How do we change the logo of the alliance?', 'The leader opens the alliance and taps on Edit. There they pick an emblem or upload a picture of their own.'],
                ['What are megastructures?', 'Gigantic constructions for which all members donate. When a level is finished, it works for the whole alliance.'],
                ['What is an alliance war?', 'Two alliances fight for points for some time. The leaders declare the war. At the end the side with the most points wins.'],
            ],
        ],
        'trade' => [
            'title' => 'Trade and contracts',
            'intro' => 'You do not have to fight to become rich.',
            'items' => [
                ['How does the marketplace work?', 'You sell what you have too much of and buy what you need. You pay with energy. You can sell what is in the mothership or on the capital.'],
                ['How do the goods get to me?', 'Freighters bring them to your mothership. They can be raided on the way. Send an escort if the cargo is valuable.'],
                ['What is the mercenary exchange?', 'There players give each other contracts: deliver something, escort a convoy or scout a planet. Who fulfills the contract gets the reward.'],
                ['What is a bounty?', 'Energy is offered for very powerful players. Who destroys their fleets gets a part of it.'],
            ],
        ],
        'rewards' => [
            'title' => 'Rewards and tasks',
            'intro' => 'Here you get gifts. Drop by every day.',
            'items' => [
                ['What do I get every day?', 'A gift for your visit and new tasks. If you come every day, the gift grows bigger and bigger.'],
                ['How do I level up?', 'You get experience for almost everything: building, researching, fighting and missions. When the bar at the top right is full, you reach the next level.'],
                ['What are achievements?', 'Goals which you reach along the way. You get titles for them which everybody can see in your profile.'],
                ['What is the story?', 'An adventure in several chapters, with Commander Voss and me. Tap on the open book on the left.'],
                ['What is a season?', 'A fast round in a galaxy of its own. Everybody starts from zero there. Your main game goes on as usual.'],
            ],
        ],
        'account' => [
            'title' => 'Account and help',
            'intro' => 'Settings, app, safety and where you get help.',
            'items' => [
                ['How do I get the game on my phone?', 'Open it in the browser and add it to the home screen. Then it starts like an app and can send you messages if you allow it.'],
                ['How do I change my profile picture?', 'Tap on the gear at the top right and then on Profile. Pick a picture or upload one of your own. All players can see it.'],
                ['Where do I change sound and voice?', 'Tap on the gear at the top right. There you find music, sounds, speech and notifications.'],
                ['Somebody is mean to me. What can I do?', 'Tap on the small flag next to the message or in the profile. Our team has a look at it, and nobody learns that it was you. You can also block the player.'],
                ['What happens if somebody cheats?', 'The game notices suspicious players and tells our team. A human looks at every case. Who really cheats gets blocked.'],
                ['Where do I get help?', 'In the forum other players help you. If it is about your account or a payment, write to the support. Only our team reads it.'],
                ['How do I delete my account?', 'In the settings under Profile, at the very bottom. Think about it carefully: afterwards everything is gone and does not come back.'],
            ],
        ],
    ],
];
