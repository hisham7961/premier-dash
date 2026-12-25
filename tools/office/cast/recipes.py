"""
Who is made out of what. Boxes are parts of a picture (left, top, right, bottom; 0 to 1, from the upper left corner).

    base     the figure of Rocketbox whose body and dress is taken
    heads    two others whose faces are mixed in, with their parts; `grain`: whose fine skin is seen (own, first, second)
    stretch  the head a little wider, higher, deeper
    skin     a colour the skin is moved towards (1, 1, 1: as it is); `hair`: the same for the hair
    cloth    what takes the colour of the cloth: (boxes, from which lightness, to which lightness)
    accent   what takes the colour of the accent, the same way
    eyes     the colour of the iris
    pale, cool, warm, purple    only what has little colour, or that one
    thin, grey   short hair: its cards stay as fine as they are, and have no colour of their own
    fixed    what is dyed once and for all: (boxes, colour, how light it may stay)
    wears    what is worn when nothing is said
    tall     height against the figure of Rocketbox
"""
ALL = [(0, 0, 1, 1)]
SHOES_UP = [(0, 0, 0.3, 0.28), (0.7, 0, 1, 0.28)]   # hands and shoes of the women lie here
SHOES_DOWN = [(0, 0.83, 0.25, 1), (0.75, 0.83, 1, 1), (0.2, 0.87, 0.335, 1), (0.665, 0.87, 0.8, 1), (0.3, 0.89, 0.42, 1), (0.58, 0.89, 0.7, 1), (0.235, 0.69, 0.335, 0.88), (0.665, 0.69, 0.765, 0.88)]  # and of the men here

PEOPLE = {
    'w01': dict(eyes=(0.3, 0.17, 0.09), base='Business_Female_01', heads=['Female_Adult_11', 'Business_Female_04'], parts=[0.34, 0.26], grain=[0.45, 0.35, 0.2], stretch=(0.985, 1.0, 1.0), skin=(1.03, 1.0, 0.98), tall=0.985,
                cloth=dict(boxes=ALL, but=SHOES_UP, dark=0.0, light=0.42), accent=dict(boxes=[(0, 0.26, 0.07, 0.51), (0.93, 0.26, 1, 0.51), (0.22, 0.49, 0.78, 0.92)], light=1, dark=0.42), wears=('navy', 'white')),
    'w02': dict(eyes=(0.27, 0.28, 0.24), base='Business_Female_02', heads=['Female_Adult_15', 'Female_Adult_14'], parts=[0.34, 0.3], grain=[0.4, 0.45, 0.15], stretch=(1.0, 0.99, 1.0), hair=(0.72, 0.66, 0.6), tall=0.97,
                cloth=dict(boxes=ALL, but=SHOES_UP), accent=dict(boxes=[(0.44, 0.46, 0.56, 0.66), (0.36, 0.785, 0.64, 0.9)], pale=0.2), wears=('burgundy', 'sand')),
    'w03': dict(eyes=(0.33, 0.22, 0.13), base='Female_Adult_05', heads=['Female_Adult_07', 'Female_Adult_09'], parts=[0.36, 0.28], grain=[0.45, 0.35, 0.2], stretch=(0.99, 1.01, 1.0), tall=0.99,
                cloth=dict(boxes=[(0.28, 0, 0.72, 0.54), (0, 0.26, 1, 0.53), (0.31, 0.5, 0.69, 0.79)]), accent=dict(boxes=[(0.44, 0.39, 0.56, 0.74), (0.28, 0.755, 0.72, 0.95)], cool=True),
                fixed=[dict(boxes=[(0, 0.53, 0.3, 1), (0.7, 0.53, 1, 1)], colour=(0.11, 0.12, 0.15))], wears=('sand', 'sky')),
    'w04': dict(eyes=(0.36, 0.25, 0.15), base='Female_Adult_14', heads=['Business_Female_03', 'Female_Adult_05'], parts=[0.32, 0.3], grain=[0.4, 0.3, 0.3], stretch=(1.01, 1.0, 1.0), hair=(0.62, 0.55, 0.5), tall=1.0,
                cloth=dict(boxes=[(0.28, 0, 0.72, 1), (0, 0.27, 1, 0.52)], but=[(0.345, 0.78, 0.43, 1)]), accent=dict(boxes=[(0.445, 0.41, 0.56, 0.54)], light=0.2, dark=0), head_accent=[(0.3, 0.72, 0.7, 0.88)], low_brow=True,
                fixed=[dict(boxes=[(0, 0.54, 0.3, 1), (0.7, 0.54, 1, 1)], colour=(0.10, 0.115, 0.15))], wears=('slate', 'white')),
    'w05': dict(eyes=(0.25, 0.25, 0.18), base='Business_Female_04', heads=['Female_Adult_07', 'Female_Adult_02'], parts=[0.34, 0.3], grain=[0.4, 0.25, 0.35], stretch=(0.98, 1.01, 1.0), hair=(1.25, 1.12, 1.0), tall=1.01,
                cloth=dict(boxes=ALL, but=SHOES_UP + [(0, 0.47, 0.31, 0.57), (0.69, 0.47, 1, 0.57)]), accent=dict(boxes=[(0.44, 0.44, 0.56, 0.7)], light=1, dark=0.45, pale=0.3), blouse=[(0.44, 0.458, 0.56, 0.6)], wears=('charcoal', 'rose')),
    'w06': dict(eyes=(0.28, 0.16, 0.09), base='Female_Adult_09', heads=['Female_Adult_06', 'Female_Adult_11'], parts=[0.4, 0.28], grain=[0.3, 0.5, 0.2], stretch=(1.0, 1.0, 1.0), skin=(0.98, 1.0, 0.99), scarf='draped', tall=0.98,
                cloth=dict(boxes=[(0.3, 0, 0.7, 0.92), (0, 0.27, 1, 0.52)], but=[(0.28, 0.9, 0.72, 1), (0.47, 0.84, 0.53, 0.94)]), accent=dict(boxes=[(0.45, 0.44, 0.55, 0.94)], light=1, dark=0.62), wears=('slate', 'sand')),
    'w07': dict(eyes=(0.27, 0.17, 0.1), base='Female_Adult_06', heads=['Business_Female_03', 'Female_Adult_07'], parts=[0.3, 0.26], grain=[0.5, 0.2, 0.3], stretch=(0.985, 1.005, 1.0), scarf='wrapped', tall=0.99,
                cloth=dict(boxes=ALL, but=SHOES_UP), accent=dict(boxes=[]), wears=('black', 'silver')),
    'm01': dict(eyes=(0.22, 0.13, 0.08), base='Business_Male_02', heads=['Male_Adult_08', 'Business_Male_01'], parts=[0.3, 0.3], grain=[0.45, 0.25, 0.3], stretch=(1.0, 1.0, 1.0), tall=0.985,
                cloth=dict(boxes=ALL, but=SHOES_DOWN + [(0.36, 0.875, 0.62, 1)], light=0.3, dark=0), accent=dict(boxes=[(0.36, 0.875, 0.62, 1)]), wears=('navy', 'silver')),
    'm02': dict(eyes=(0.24, 0.14, 0.08), base='Business_Male_05', heads=['Male_Adult_07', 'Male_Adult_15'], parts=[0.34, 0.24], grain=[0.45, 0.4, 0.15], stretch=(1.0, 0.995, 1.0), tall=1.01,
                cloth=dict(boxes=ALL, but=SHOES_DOWN + [(0.36, 0.875, 0.62, 1)]), accent=dict(boxes=[(0.38, 0.875, 0.6, 1)]),
                fixed=[dict(boxes=[(0.43, 0.42, 0.57, 0.64), (0.29, 0.39, 0.4, 0.57), (0.6, 0.39, 0.71, 0.57)], colour=(0.78, 0.8, 0.83), purple=True, light=1, dark=0.3)], wears=('charcoal', 'teal')),
    'm03': dict(thin=True, grey=(1.12, 1.03, 0.92), eyes=(0.26, 0.31, 0.35), base='Male_Adult_03', heads=['Male_Adult_14', 'Male_Adult_08'], parts=[0.3, 0.3], grain=[0.4, 0.4, 0.2], stretch=(1.0, 1.0, 1.0), skin=(0.95, 1.0, 1.03), cards=(1.5, 1.42, 1.36), tall=0.995,
                cloth=dict(boxes=[(0.32, 0, 0.68, 0.91), (0, 0.43, 0.29, 0.835), (0.7, 0.43, 1, 0.835)], but=[(0.24, 0.4, 0.355, 0.77)]), accent=dict(boxes=[(0.24, 0.4, 0.355, 0.76), (0.45, 0.465, 0.55, 0.63), (0.04, 0.83, 0.26, 0.87), (0.74, 0.83, 0.96, 0.87)], warm=True), wears=('slate', 'sky')),
    'm04': dict(eyes=(0.25, 0.28, 0.27), base='Business_Male_04', heads=['Male_Adult_14', 'Business_Male_03'], parts=[0.32, 0.3], grain=[0.4, 0.2, 0.4], stretch=(1.0, 1.0, 1.0), tall=1.0,
                cloth=dict(boxes=[(0.3, 0.07, 0.7, 0.5), (0.3, 0.44, 0.7, 0.86)], but=[(0.46, 0.545, 0.545, 0.7), (0.27, 0.42, 0.34, 0.6), (0.67, 0.42, 0.73, 0.6), (0.27, 0, 0.335, 0.3), (0.66, 0, 0.73, 0.3)]),
                accent=dict(boxes=[(0, 0.43, 0.29, 0.84), (0.715, 0.43, 1, 0.84), (0.27, 0.42, 0.34, 0.6), (0.67, 0.42, 0.73, 0.6), (0.27, 0, 0.335, 0.3), (0.66, 0, 0.73, 0.3), (0.46, 0.545, 0.545, 0.7), (0.49, 0.84, 0.6, 0.93)]),
                fixed=[dict(boxes=[(0, 0, 0.28, 0.42), (0.71, 0, 1, 0.42)], colour=(0.13, 0.13, 0.14))], wears=('charcoal', 'white')),
    'm05': dict(eyes=(0.3, 0.2, 0.12), base='Male_Adult_02', heads=['Business_Male_03', 'Business_Male_06'], parts=[0.34, 0.28], grain=[0.4, 0.4, 0.2], stretch=(0.99, 1.005, 1.0), tall=1.005,
                cloth=dict(boxes=[(0.32, 0.04, 0.68, 0.85), (0, 0.43, 0.31, 0.835), (0.69, 0.43, 1, 0.835)]), accent=dict(boxes=[(0.45, 0.415, 0.55, 0.515)], light=0.33, dark=0), wears=('olive', 'white')),
    'm06': dict(eyes=(0.28, 0.17, 0.1), base='Business_Male_06', heads=['Male_Adult_07', 'Male_Adult_02'], parts=[0.36, 0.26], grain=[0.4, 0.4, 0.2], stretch=(1.0, 1.0, 1.0), tall=0.99,
                cloth=dict(boxes=[(0, 0.018, 0.305, 0.47), (0.695, 0.018, 1, 0.47)]), accent=dict(boxes=[(0.32, 0, 0.68, 0.8), (0, 0.44, 0.32, 0.835), (0.68, 0.44, 1, 0.835)]), wears=('charcoal', 'sky')),
    'm07': dict(eyes=(0.21, 0.12, 0.07), base='Male_Adult_19', heads=['Male_Adult_15', 'Male_Adult_21'], parts=[0.4, 0.26], grain=[0.4, 0.45, 0.15], stretch=(0.985, 1.0, 1.0), tall=1.0,
                cloth=dict(boxes=ALL, but=[(0, 0.81, 0.34, 1), (0.66, 0.81, 1, 1), (0.23, 0.7, 0.335, 0.84), (0.665, 0.7, 0.77, 0.84)]), accent=dict(boxes=[], pattern=True), wears=('ivory', 'white')),
    'm08': dict(eyes=(0.25, 0.14, 0.08), base='Male_Adult_21', heads=['Male_Adult_15', 'Business_Male_06'], parts=[0.34, 0.28], grain=[0.45, 0.3, 0.25], stretch=(1.0, 1.005, 1.0), tall=1.01,
                cloth=dict(boxes=ALL, but=[(0, 0.81, 0.34, 1), (0.66, 0.81, 1, 1), (0.23, 0.7, 0.335, 0.84), (0.665, 0.7, 0.77, 0.84)]), accent=dict(boxes=[], pattern=True), wears=('ivory', 'rose')),
}
