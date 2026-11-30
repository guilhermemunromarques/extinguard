import Konva from 'konva';

export function createExtinguisherMarker(placement, position, options = {}) {
    const group = new Konva.Group({
        x: position.x,
        y: position.y,
        draggable: Boolean(options.draggable),
        name: `extinguisher-${placement.id}`,
    });

    // Extinguisher occupied placement slots always use the default red color
    const baseColor = '#dc2626';

    // Use the offset calculated by overlap.js directly
    const labelOffset = options.labelOffset || { x: 50, y: -30 };
    const labelX = labelOffset.x;
    const labelY = labelOffset.y;

    // 1. Marker body first (Drawn at the bottom of the group stack)
    // Side Hose & Nozzle (White stroke)
    group.add(new Konva.Line({
        points: [5, -3, 9, -1, 9, 7, 6, 9],
        stroke: '#ffffff',
        strokeWidth: 2.5,
        lineCap: 'round',
        lineJoin: 'round',
    }));

    // Main Tank Body (Uniform fill, white stroke)
    group.add(new Konva.Rect({
        x: -8,
        y: -4,
        width: 16,
        height: 24,
        cornerRadius: 6,
        fill: baseColor,
        stroke: '#ffffff',
        strokeWidth: 2,
        shadowColor: '#000000',
        shadowBlur: 5,
        shadowOpacity: 0.25,
    }));

    // Valve / Neck on top (Uniform fill, white stroke)
    group.add(new Konva.Rect({
        x: -3,
        y: -9,
        width: 6,
        height: 5,
        cornerRadius: 1,
        fill: baseColor,
        stroke: '#ffffff',
        strokeWidth: 2,
    }));

    // Pronounced Handle / Lever (Closed polygon filled with baseColor and white stroke)
    group.add(new Konva.Line({
        points: [
            -2, -8,
            -11, -13,
            -9, -15,
            -1, -10
        ],
        fill: baseColor,
        stroke: '#ffffff',
        strokeWidth: 2,
        closed: true,
        lineJoin: 'round',
    }));

    // 2. Leader line second (Drawn over the marker body so the anchor point connection is visible)
    // Outer Casing (Creates a clean "cutout" halo over black blueprint walls)
    group.add(new Konva.Line({
        points: [0, 0, labelX, labelY],
        stroke: options.textColor === '#f4f4f5' ? '#18181b' : '#ffffff', // Dark casing in dark mode, White casing in light mode
        strokeWidth: 4,
        lineCap: 'round',
    }));

    // Inner Core Line (Sharp, high-visibility dashed or solid line on top)
    group.add(new Konva.Line({
        points: [0, 0, labelX, labelY],
        stroke: '#2563eb', // Vibrant blue (or options.textColor for neutral text match)
        strokeWidth: 2,
        dash: [4, 3],
        lineCap: 'round',
    }));

    // 3. Label last (Drawn at the top of the group stack, cleanly overlapping the line endpoint)
    const label = new Konva.Label({ x: labelX, y: labelY });
    label.add(new Konva.Tag({
        fill: options.labelBackground ?? 'rgba(255, 255, 255, 0.88)',
        stroke: '#d4d4d8',
        strokeWidth: 1,
        cornerRadius: 6,
        shadowColor: '#000000',
        shadowBlur: 4,
        shadowOpacity: 0.15,
    }));
    label.add(new Konva.Text({
        text: `${placement.code}\n${placement.serialNumber || 'Sem equipamento'}`,
        fontSize: 11,
        lineHeight: 1.2,
        fill: options.textColor ?? '#18181b',
        padding: 4,
    }));
    group.add(label);

    // Drag-vs-click state machine
    let isDragging = false;

    group.on('pointerdown', () => {
        isDragging = false;
    });

    group.on('dragstart', () => {
        isDragging = true;
    });

    group.on('click tap', () => {
        if (isDragging) {
            return;
        }
        options.onSelect?.(placement);
    });

    return group;
}
