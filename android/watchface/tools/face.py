#!/usr/bin/env python3
"""Writes res/raw/watchface.xml, the watch face in the Watch Face Format: python3 tools/face.py"""
import os
from xml.sax.saxutils import escape, quoteattr as q

RES = os.path.join(os.path.dirname(__file__), '../src/main/res/')
GAME = 'eu.galaxyofdrones.app/eu.galaxyofdrones.wear.'
C1, C2 = '[CONFIGURATION.color.0]', '[CONFIGURATION.color.1]'
SOFT = '#C4D2E8'
PLANETS = {1: 'green', 2: 'ocean', 3: 'gold', 4: 'moon', 5: 'lava', 6: 'ice', 7: 'violet'}
COLORS = {'green': ('#A6E36B', '#4FD0A5'), 'ocean': ('#6FC3FF', '#4F8DFF'), 'gold': ('#FFC56B', '#FF8F4A'),
          'moon': ('#E4ECF8', '#9FB2D4'), 'lava': ('#FF9A5C', '#FF5340'), 'ice': ('#5FEBEF', '#2FB6D9'),
          'violet': ('#D7A0FF', '#9A6BFF'), 'rose': ('#FF9EC7', '#FF5E9C')}
SKIES = ['blue', 'gold', 'green', 'red']
FLAVORS = [('ocean', 2, 'blue', 'ocean'), ('lava', 5, 'red', 'lava'), ('violet', 7, 'blue', 'violet'),
           ('green', 1, 'green', 'green'), ('gold', 3, 'gold', 'gold'), ('ice', 6, 'green', 'ice'), ('moon', 4, 'gold', 'moon')]

out = []
w = out.append


def dim(value, mode='AMBIENT'):
    return f'<Variant mode="{mode}" target="alpha" value="{value}"/>'


def box(x, y, width, height):
    return f'x="{x}" y="{y}" width="{width}" height="{height}"'


def image(x, y, width, height, resource, inner='', **more):
    more = ''.join(f' {k}={q(str(v))}' for k, v in more.items())
    return f'<PartImage {box(x, y, width, height)}{more}>{inner}<Image resource="{resource}"/></PartImage>'


def text(x, y, width, height, size, value, color='#FFFFFF', font='exo_medium', align='CENTER', inner='', space=0, after=''):
    return (f'<PartText {box(x, y, width, height)}>{inner}<Text align="{align}" ellipsis="TRUE" maxLines="1">'
            f'<Font family="{font}" size="{size}" color="{color}" letterSpacing="{space}">{value}</Font></Text>{after}</PartText>')


def template(pattern, *values):
    return f'<Template>{pattern}' + ''.join(f'<Parameter expression={q(v)}/>' for v in values) + '</Template>'


def when(cases, default=''):
    """cases: (expression, content)"""
    names = [f'is{i}' for i in range(len(cases))]
    return ('<Condition><Expressions>'
            + ''.join(f'<Expression name="{n}"><![CDATA[{e}]]></Expression>' for n, (e, _) in zip(names, cases))
            + '</Expressions>' + ''.join(f'<Compare expression="{n}">{c}</Compare>' for n, (_, c) in zip(names, cases))
            + (f'<Default>{default}</Default>' if default else '') + '</Condition>')


def group(name, x, y, width, height, inner, more=''):
    return f'<Group name="{name}" {box(x, y, width, height)}{more}>{inner}</Group>'


def arc(radius, start, end, thickness, color, inner='', direction='CLOCKWISE', size=450):
    return (f'<Arc centerX="{size / 2:g}" centerY="{size / 2:g}" width="{radius * 2:g}" height="{radius * 2:g}" startAngle="{start}" '
            f'endAngle="{end}" direction="{direction}"><Stroke color="{color}" thickness="{thickness}" cap="ROUND"/>{inner}</Arc>')


def curved(start, end, value, align, radius, color='#FFFFFF', inner=''):
    """A text along the lower edge, it reads from the left to the right."""
    return (f'<PartText {box(0, 0, 450, 450)}>{inner}<TextCircular centerX="225" centerY="225" width="{radius * 2}" height="{radius * 2}" '
            f'startAngle="{start}" endAngle="{end}" direction="COUNTER_CLOCKWISE" align="{align}">'
            f'<Font family="exo_bold" size="20" color="{color}">{value}</Font></TextCircular></PartText>')


# Settings -----------------------------------------------------------------------------------------------------------
w('<?xml version="1.0" encoding="utf-8"?>\n<!-- Written by tools/face.py, please change it there. -->')
w('<WatchFace width="450" height="450" clipShape="CIRCLE">')
w('<Metadata key="CLOCK_TYPE" value="DIGITAL"/><Metadata key="PREVIEW_TIME" value="10:08:36"/>')
w('<UserConfigurations>')
w('<ListConfiguration id="planet" displayName="planet" icon="icon_ocean" defaultValue="2">')
for i, name in PLANETS.items():
    w(f'<ListOption id="{i}" displayName="planet_{name}" icon="icon_{name}"/>')
w('</ListConfiguration>')
w('<ColorConfiguration id="color" displayName="color" defaultValue="ocean">')
for name, colors in COLORS.items():
    w(f'<ColorOption id="{name}" displayName="color_{name}" colors="{" ".join(colors)}"/>')
w('</ColorConfiguration>')
w('<ListConfiguration id="sky" displayName="sky" icon="icon_sky_blue" defaultValue="blue">')
for name in SKIES:
    w(f'<ListOption id="{name}" displayName="sky_{name}" icon="icon_sky_{name}"/>')
w('</ListConfiguration>')
w('<BooleanConfiguration id="drone" displayName="drone" defaultValue="TRUE"/>')
w('<BooleanConfiguration id="health" displayName="health" defaultValue="TRUE"/>')
w('<Flavors defaultValue="ocean">')
for name, planet, sky, color in FLAVORS:
    w(f'<Flavor id="{name}" displayName="planet_{name}" icon="preview_{name}"><Configuration id="planet" optionId="{planet}"/>'
      f'<Configuration id="sky" optionId="{sky}"/><Configuration id="color" optionId="{color}"/></Flavor>')
w('</Flavors></UserConfigurations>')

w('<Scene backgroundColor="#000000">')
# Sky ----------------------------------------------------------------------------------------------------------------
tilt = lambda n: (f'x="{n}/40 * clamp([ACCELEROMETER_ANGLE_X], -40, 40)" y="{n}/40 * clamp([ACCELEROMETER_ANGLE_Y], -40, 40)"')
w('<ListConfiguration id="sky">')
for name in SKIES:
    w(f'<ListOption id="{name}">' + group(f'sky_{name}', -12, -12, 474, 474, image(0, 0, 474, 474, f'sky_{name}', dim(0)), '')
      .replace('>', f'><Gyro {tilt(-9)}/>', 1) + '</ListOption>')
w('</ListConfiguration>')
# Planet -------------------------------------------------------------------------------------------------------------
w('<ListConfiguration id="planet">')
for i, name in PLANETS.items():
    w(f'<ListOption id="{i}">' + group(f'planet_{name}', 10, 214, 430, 236,
      f'<Gyro {tilt(5)}/>'
      f'<PartAnimatedImage {box(0, 0, 430, 236)}>{dim(0)}<Thumbnail resource="horizon_{i}_still"/>'
      f'<AnimationController play="ON_VISIBLE" repeat="TRUE" resumePlayBack="TRUE"/>'
      f'<AnimatedImage resource="horizon_{i}" format="WEBP" thumbnail="horizon_{i}_still"/></PartAnimatedImage>') + '</ListOption>')
w('</ListConfiguration>')
w(image(0, 214, 450, 236, 'rim', dim(150), alpha=0, tintColor=C1))
# A veil under the numbers, so that they can be read on each planet.
w(image(0, 0, 450, 450, 'veil', dim(0)))

# Ring ---------------------------------------------------------------------------------------------------------------
w(image(0, 0, 450, 450, 'ring', dim(0), tintColor=C1, alpha=210))
percent = 'clamp([BATTERY_PERCENT], 0, 100)'
steps = 'clamp([STEP_COUNT] * 100 / ([STEP_GOAL] > 0 ? [STEP_GOAL] : 10000), 0, 100)'
w(f'<PartDraw {box(0, 0, 450, 450)}>{dim(0)}'
  + arc(200, 233, 307, 7, '#33FFFFFF') + arc(200, 53, 127, 7, '#33FFFFFF') + '</PartDraw>')
w(f'<PartDraw {box(0, 0, 450, 450)}>{dim(0)}' + arc(200, 233, 307, 7, C1, f'<Transform target="endAngle" value={q("233 + 0.74 * " + percent)}/>')
  + '</PartDraw>')
w(f'<PartDraw {box(0, 0, 450, 450)}>{dim(0)}' + arc(200, 126, 127, 7, C2, f'<Transform target="startAngle" value={q("127 - 0.74 * " + steps)}/>')
  + '</PartDraw>')
# Battery and steps stand below their arc.
w(f'<PartDraw {box(20, 352, 74, 60)} alpha="0"><Launch target="BATTERY_STATUS"/><Rectangle x="0" y="0" width="74" height="60">'
  '<Fill color="#000000"/></Rectangle></PartDraw>')
w(when([('[BATTERY_CHARGING_STATUS] == TRUE', image(50, 352, 20, 20, 'ic_charging', dim(0), tintColor='#8CF58A')),
        ('[BATTERY_PERCENT] <= 15', image(50, 352, 20, 20, 'ic_battery', dim(0), tintColor='#FF7A6B'))],
       image(50, 352, 20, 20, 'ic_battery', dim(0), tintColor='#FFFFFF')))
w(curved(223, 190, template('%d%%', '[BATTERY_PERCENT]'), 'START', 193, inner=dim(0)))
w(image(380, 352, 20, 20, 'ic_steps', dim(0), tintColor='#FFFFFF'))
w(curved(170, 137, template('%s', 'numberFormat("#,###", [STEP_COUNT])'), 'END', 193, inner=dim(0)))

# The drone flies with the seconds -----------------------------------------------------------------------------------
w('<BooleanConfiguration id="drone"><BooleanOption id="TRUE">' + group('drone', 0, 0, 450, 450,
  f'<Transform target="angle" value="[SECOND_MILLISECOND] * 6"/>{dim(0)}' + image(0, 0, 450, 450, 'tail', tintColor=C1)
  + image(210, 0, 30, 30, 'drone')) + '</BooleanOption></BooleanConfiguration>')

# Top: moon, messages, weather and pulse -----------------------------------------------------------------------------
moon = 'floor([MOON_PHASE_POSITION] + 0.5)'
phases = [(f'[MOON_PHASE_TYPE] == {i}', image(0, 0, 26, 26, f'moon_{i}')) for i in range(8)]
w(group('moon', 212, 36, 26, 26, '<Launch target="ALARM"/>' + dim(0) + when(phases[1:], phases[0][1])))
w(when([('[UNREAD_NOTIFICATION_COUNT] > 0', group('unread', 244, 37, 44, 24, '<Launch target="MESSAGE"/>' + dim(0)
  + f'<PartDraw {box(0, 1, 32, 22)}><RoundRectangle x="0" y="0" width="32" height="22" cornerRadiusX="11" cornerRadiusY="11">'
    '<Fill color="#FF4D5E"/></RoundRectangle></PartDraw>'
  + text(0, 1, 32, 22, 15, template('%d', '[UNREAD_NOTIFICATION_COUNT]'), font='exo_bold')))]))
weather = {'wx_heavy': (4,), 'wx_rain': (6, 12), 'wx_snow': (5, 7, 11), 'wx_sleet': (10,), 'wx_thunder': (9,), 'wx_fog': (3, 13),
           'wx_wind': (15,), 'wx_cloudy': (2, 0)}
condition = '[WEATHER.CONDITION]'
icon = lambda name: image(0, 1, 30, 30, name)
sky = [(' || '.join(f'{condition} == {i}' for i in ids), icon(name)) for name, ids in weather.items()]
sky += [(f'({condition} == 1 || {condition} == 8 || {condition} == 14) && [WEATHER.IS_DAY] == FALSE', icon('wx_night')),
        (f'{condition} == 14', icon('wx_partly'))]
w(when([('[WEATHER.IS_AVAILABLE] == TRUE', group('weather', 108, 70, 100, 34, dim(0) + when(sky, icon('wx_sunny'))
  + text(36, 0, 64, 32, 25, template('%d°', '[WEATHER.TEMPERATURE]'), align='START')))],
  # Without the weather the left side shows the week.
  group('week', 104, 70, 100, 34, dim(0) + text(0, 0, 92, 32, 22, template('#%d', '[WEEK_IN_YEAR]'), C1, align='END'))))
w('<BooleanConfiguration id="health"><BooleanOption id="TRUE">' + group('pulse', 250, 70, 100, 34,
  '<Launch target="HEALTH_HEART_RATE"/>' + dim(0)
  + image(0, 4, 24, 24, 'ic_heart', '<Transform target="scaleX" value="[HEART_RATE] &gt; 0 ? 0.94 + 0.10 * abs(sin(3.1416 * [SECOND_MILLISECOND])) : 0.94"/>'
    '<Transform target="scaleY" value="[HEART_RATE] &gt; 0 ? 0.94 + 0.10 * abs(sin(3.1416 * [SECOND_MILLISECOND])) : 0.94"/>', tintColor='#FF6B81', pivotX=.5, pivotY=.5)
  + when([('[HEART_RATE] > 0', text(30, 0, 66, 32, 25, template('%d', '[HEART_RATE]'), align='START'))],
         text(30, 0, 66, 32, 25, '--', align='START'))) + '</BooleanOption></BooleanConfiguration>')

# Time ---------------------------------------------------------------------------------------------------------------
w(f'<PartText {box(90, 104, 270, 28)}>{dim(200)}<Launch target="CALENDAR"/><Text align="CENTER" maxLines="1">'
  f'<Font family="exo_bold" size="21" color="{C1}" letterSpacing="0.06"><Upper>'
  + template('%s  %s %s', '[DAY_OF_WEEK_S]', '[DAY]', '[MONTH_S]') + '</Upper></Font></Text></PartText>')


def clock(font, size, left, right, alpha, ambient):
    part = lambda x, width, pattern, color, align: (f'<TimeText {box(x, 0, width, 112)} format="{pattern}" hourFormat="SYNC_TO_DEVICE" '
                                                    f'align="{align}"><Font family="{font}" size="{size}" color="{color}"/></TimeText>')
    return (f'<DigitalClock {box(65, 120, 320, 112)} alpha="{alpha}">{dim(ambient)}' + part(0, 148, 'hh', left, 'END')
            + part(172, 148, 'mm', right, 'START') + '</DigitalClock>')


w(clock('exo_bold', 108, '#FFFFFF', C1, 255, 0))
w(clock('exo_medium', 108, '#D5DEEE', C1, 0, 215))
w(f'<PartDraw {box(215, 150, 20, 60)}>{dim(140)}'
  + ''.join(f'<Ellipse x="5" y="{y}" width="10" height="10"><Fill color="#FFFFFF"/></Ellipse>' for y in (10, 40)) + '</PartDraw>')


# Complications of the game ------------------------------------------------------------------------------------------
TINT = {'tintColor': C1}
share = ('clamp(([COMPLICATION.RANGED_VALUE_VALUE] - [COMPLICATION.RANGED_VALUE_MIN]) / '
         '([COMPLICATION.RANGED_VALUE_MAX] - [COMPLICATION.RANGED_VALUE_MIN]), 0, 1)')
goal = 'clamp([COMPLICATION.GOAL_PROGRESS_VALUE] / [COMPLICATION.GOAL_PROGRESS_TARGET_VALUE], 0, 1)'
TEXT, TITLE, MONO = '[COMPLICATION.TEXT]', '[COMPLICATION.TITLE]', '[COMPLICATION.MONOCHROMATIC_IMAGE]'


def face(n):
    """The content of a round one: a picture or the title above, the value below."""
    k = n / 76
    value = lambda y, size: text(round(5 * k), round(y * k), round(66 * k), round(30 * k), round(size * k),
                                 template('%s', TEXT), font='exo_bold')
    mono = image(round(26 * k), round(11 * k), round(24 * k), round(24 * k), MONO, **TINT)
    title = text(round(10 * k), round(13 * k), round(56 * k), round(20 * k), round(14 * k), template('%s', TITLE), C1)
    return when([(f'{MONO} != null', mono + value(34, 20)), (f'{TITLE} != null', title + value(34, 20))], value(23, 24))


def round_slot(slot, name, x, y, n, source, kind, system, system_kind):
    plate = (f'<PartDraw {box(0, 0, n, n)}><Ellipse x="2" y="2" width="{n - 4}" height="{n - 4}"><Fill color="#A6060C18"/>'
             f'<Stroke color="#40FFFFFF" thickness="1.5"/></Ellipse></PartDraw>')
    ring = lambda value: (f'<PartDraw {box(0, 0, n, n)}><Ellipse x="2" y="2" width="{n - 4}" height="{n - 4}"><Fill color="#A6060C18"/></Ellipse></PartDraw>'
                          f'<PartDraw {box(0, 0, n, n)}>' + arc(n / 2 - 4, -135, 135, 4, '#3DFFFFFF', size=n) + '</PartDraw>'
                          f'<PartDraw {box(0, 0, n, n)}>' + arc(n / 2 - 4, -135, 135, 4, C1, f'<Transform target="endAngle" value={q(f"-135 + 270 * {value}")}/>', size=n)
                          + '</PartDraw>')
    d = round(n * .2)
    w(f'<ComplicationSlot {box(x, y, n, n)} slotId="{slot}" name="{name}" displayName="slot_{name}" '
      'supportedTypes="RANGED_VALUE GOAL_PROGRESS SHORT_TEXT MONOCHROMATIC_IMAGE SMALL_IMAGE EMPTY">'
      f'<DefaultProviderPolicy primaryProvider="{GAME}{source}" primaryProviderType="{kind}" '
      f'defaultSystemProvider="{system}" defaultSystemProviderType="{system_kind}"/>'
      f'<BoundingOval {box(0, 0, n, n)} outlinePadding="2"/>{dim(0)}'
      f'<Complication type="SHORT_TEXT">{plate}{face(n)}</Complication>'
      f'<Complication type="RANGED_VALUE">{ring(share)}{face(n)}</Complication>'
      f'<Complication type="GOAL_PROGRESS">{ring(goal)}{face(n)}</Complication>'
      f'<Complication type="MONOCHROMATIC_IMAGE">{plate}{image(d, d, n - 2 * d, n - 2 * d, MONO, **TINT)}</Complication>'
      f'<Complication type="SMALL_IMAGE">{plate}{image(d, d, n - 2 * d, n - 2 * d, "[COMPLICATION.SMALL_IMAGE]")}</Complication>'
      '</ComplicationSlot>')


width, height = 250, 36
pill = (f'<PartDraw {box(0, 0, width, height)}><RoundRectangle x="1" y="1" width="{width - 2}" height="{height - 2}" cornerRadiusX="17" cornerRadiusY="17">'
        f'<Fill color="#B3060C18"/><Stroke color="#40FFFFFF" thickness="1.5"/></RoundRectangle></PartDraw>')
long = when([(f'{MONO} != null', image(12, 7, 22, 22, MONO, **TINT) + text(40, 3, 198, 30, 19, template('%s', TEXT), align='START'))],
            text(14, 3, 222, 30, 19, template('%s', TEXT)))
w(f'<ComplicationSlot {box(100, 236, width, height)} slotId="0" name="news" displayName="slot_news" supportedTypes="LONG_TEXT SHORT_TEXT EMPTY">'
  f'<DefaultProviderPolicy primaryProvider="{GAME}GalaxyComplication" primaryProviderType="LONG_TEXT" '
  'defaultSystemProvider="NEXT_EVENT" defaultSystemProviderType="LONG_TEXT"/>'
  f'<BoundingRoundBox {box(0, 0, width, height)} cornerRadius="18" outlinePadding="2"/>{dim(0)}'
  f'<Complication type="LONG_TEXT">{pill}{long}</Complication><Complication type="SHORT_TEXT">{pill}{long}</Complication></ComplicationSlot>')
round_slot(1, 'left', 82, 284, 76, 'EnergyComplication', 'SHORT_TEXT', 'DATE', 'SHORT_TEXT')
round_slot(2, 'center', 184, 284, 82, 'NextComplication', 'SHORT_TEXT', 'SUNRISE_SUNSET', 'SHORT_TEXT')
round_slot(3, 'right', 292, 284, 76, 'StorageComplication', 'RANGED_VALUE', 'WATCH_BATTERY', 'RANGED_VALUE')
round_slot(4, 'bottom', 193, 374, 64, 'LevelComplication', 'RANGED_VALUE', 'UNREAD_NOTIFICATION_COUNT', 'SHORT_TEXT')
w('</Scene></WatchFace>')

os.makedirs(RES + 'raw', exist_ok=True)
with open(RES + 'raw/watchface.xml', 'w', encoding='utf-8') as file:
    file.write('\n'.join(out) + '\n')
