let cachedFingerprint = '';
let cachedOffsets = new Map();

// Helper to check if line segment (x1,y1) to (x2,y2) intersects marker box {left, top, right, bottom}
function lineIntersectsBox(x1, y1, x2, y2, box) {
    // If either endpoint is inside the box
    if ((x1 >= box.left && x1 <= box.right && y1 >= box.top && y1 <= box.bottom) ||
        (x2 >= box.left && x2 <= box.right && y2 >= box.top && y2 <= box.bottom)) {
        return true;
    }

    // Check intersection with the 4 edges of the box
    const edges = [
        { ax: box.left, ay: box.top, bx: box.right, by: box.top },       // top
        { ax: box.right, ay: box.top, bx: box.right, by: box.bottom },   // right
        { ax: box.right, ay: box.bottom, bx: box.left, by: box.bottom }, // bottom
        { ax: box.left, ay: box.bottom, bx: box.left, by: box.top }      // left
    ];

    for (const edge of edges) {
        if (segmentsIntersect(x1, y1, x2, y2, edge.ax, edge.ay, edge.bx, edge.by)) {
            return true;
        }
    }

    return false;
}

// Standard line segment intersection helper
function segmentsIntersect(x1, y1, x2, y2, x3, y3, x4, y4) {
    const denom = (y4 - y3) * (x2 - x1) - (x4 - x3) * (y2 - y1);
    if (denom === 0) return false;
    const ua = ((x4 - x3) * (y1 - y3) - (y4 - y3) * (x1 - x3)) / denom;
    const ub = ((x2 - x1) * (y1 - y3) - (y2 - y1) * (x1 - x3)) / denom;
    return (ua >= 0 && ua <= 1 && ub >= 0 && ub <= 1);
}

export function withOverlapOffsets(
    placements,
    threshold = 48,
    logicalWidth = 1600,
    logicalHeight = 1000,
    stageWidth = 800,
    stageHeight = 500,
    labelWidth = 135,  // Increased width to comfortably fit codes and serial numbers
    labelHeight = 54   // Increased height to fully enclose 2-line cards without overlapping
) {
    const offsets = new Map();
    if (!placements || placements.length === 0) return offsets;

    const valid = placements.filter(p => p.x !== null && p.y !== null);
    const visited = new Set();
    const clusters = [];

    // Scale factors to convert logical PDF coordinates to canvas screen pixels
    const scaleX = stageWidth / logicalWidth;
    const scaleY = stageHeight / logicalHeight;

    // Pre-calculate all pin screen positions for pin-to-label collision checks
    const allPins = valid.map(p => ({
        id: p.id,
        x: Number(p.x) * scaleX,
        y: Number(p.y) * scaleY
    }));

    // Group nearby placements into clusters using screen pixel coordinates (Breadth-First Search)
    valid.forEach(p1 => {
        if (visited.has(p1.id)) return;

        const cluster = [p1];
        visited.add(p1.id);
        const queue = [p1];

        while (queue.length > 0) {
            const current = queue.pop();
            const currPx = Number(current.x) * scaleX;
            const currPy = Number(current.y) * scaleY;

            valid.forEach(p2 => {
                if (!visited.has(p2.id)) {
                    const p2Px = Number(p2.x) * scaleX;
                    const p2Py = Number(p2.y) * scaleY;
                    const dist = Math.hypot(p2Px - currPx, p2Py - currPy);

                    if (dist <= threshold) {
                        visited.add(p2.id);
                        cluster.push(p2);
                        queue.push(p2);
                    }
                }
            });
        }
        // After building the cluster via BFS queue:
        clusters.push(cluster.sort((a, b) => Number(a.id) - Number(b.id)));
    });

    const defaultX = 20; // closer horizontally
    const defaultY = -15; // closer vertically
    const baseRadius = Math.hypot(defaultX, defaultY);
    const baseAngle = Math.atan2(defaultY, defaultX);

    // Track global label bounding boxes and leader line segments in screen space to prevent cross-cluster collisions
    const placedBoxes = [];
    const placedLines = [];

    const checkCollision = (box, currentPinId, lineStart, lineEnd) => {
        // Check collision with already placed label boxes
        const intersectsBox = placedBoxes.some(b =>
            !(box.right < b.left || box.left > b.right || box.bottom < b.top || box.top > b.bottom)
        );
        if (intersectsBox) return true;

        // Check if this label box covers any marker pin position (excluding its own pin)
        const coversPin = allPins.some(pin => {
            if (pin.id === currentPinId) return false;
            // Pin radius clearance buffer (~18px)
            return pin.x >= box.left - 10 && pin.x <= box.right + 10 &&
                   pin.y >= box.top - 10 && pin.y <= box.bottom + 10;
        });
        if (coversPin) return true;

        // Check if this leader line intersects any already-placed label boxes
        const lineCrossesBox = placedBoxes.some(b => lineIntersectsBox(lineStart.x, lineStart.y, lineEnd.x, lineEnd.y, b));
        if (lineCrossesBox) return true;

        // Check if any already-placed leader line intersects this new label box
        const boxCrossesLine = placedLines.some(l => lineIntersectsBox(l.x1, l.y1, l.x2, l.y2, box));
        if (boxCrossesLine) return true;

        return false;
    };

    const getBox = (pinPx, pinPy, labelX, labelY) => ({
        left: pinPx + labelX,
        top: pinPy + labelY,
        right: pinPx + labelX + labelWidth,
        bottom: pinPy + labelY + labelHeight
    });

    // Helper to process individual markers (single items)
    const processIndividualMarker = (placement, index = 0) => {
        const pinPx = Number(placement.x) * scaleX;
        const pinPy = Number(placement.y) * scaleY;

        let labelX = defaultX;
        let labelY = defaultY;
        let box = getBox(pinPx, pinPy, labelX, labelY);
        let lineStart = { x: pinPx, y: pinPy };
        let lineEnd = { x: pinPx + labelX, y: pinPy + labelY };

        const padding = 15;
        let attempts = 0;
        const maxAttempts = 32;

        // Test default position first
        let hasConflict = checkCollision(box, placement.id, lineStart, lineEnd) ||
            box.left < padding || box.right > (stageWidth - padding) ||
            box.top < padding || box.bottom > (stageHeight - padding);

        if (hasConflict) {
            // Strict Clockwise Search prioritizing closest radii first
            // We test multiple tight concentric rings, stepping 45 degrees (PI/4) clockwise per ring
            const angleStep = Math.PI / 4;
            let found = false;

            // Test progressive radius tiers starting very close to the pin
            const radiiTiers = [baseRadius, baseRadius + 15, baseRadius + 30, baseRadius + 45, baseRadius + 65];

            for (const radius of radiiTiers) {
                if (found) break;

                // 8 directions around the clock (0 to 360 degrees in 45-degree steps)
                for (let step = 0; step < 8; step++) {
                    // Clockwise progression starting from baseAngle + index offset
                    let angle = baseAngle + (index * 0.2) + (step * angleStep);

                    labelX = Math.cos(angle) * radius;
                    labelY = Math.sin(angle) * radius;

                    box = getBox(pinPx, pinPy, labelX, labelY);
                    lineEnd = { x: pinPx + labelX, y: pinPy + labelY };

                    const outOfBounds =
                        box.left < padding ||
                        box.right > (stageWidth - padding) ||
                        box.top < padding ||
                        box.bottom > (stageHeight - padding);

                    const collision = checkCollision(box, placement.id, lineStart, lineEnd);

                    if (!outOfBounds && !collision) {
                        found = true;
                        break;
                    }
                }
            }

            // Fallback if tight tiers were exhausted
            while (!found && attempts < maxAttempts) {
                let angle = baseAngle + (attempts * angleStep);
                let radius = baseRadius + 80 + (attempts * 15);

                labelX = Math.cos(angle) * radius;
                labelY = Math.sin(angle) * radius;
                box = getBox(pinPx, pinPy, labelX, labelY);
                lineEnd = { x: pinPx + labelX, y: pinPy + labelY };

                const outOfBounds = box.left < padding || box.right > (stageWidth - padding) || box.top < padding || box.bottom > (stageHeight - padding);
                if (!outOfBounds && !checkCollision(box, placement.id, lineStart, lineEnd)) {
                    break;
                }
                attempts++;
            }
        }

        // Final fallback boundary clamp
        box = getBox(pinPx, pinPy, labelX, labelY);
        if (box.left < padding) labelX += (padding - box.left);
        if (box.right > stageWidth - padding) labelX -= (box.right - (stageWidth - padding));
        if (box.top < padding) labelY += (padding - box.top);
        if (box.bottom > stageHeight - padding) labelY -= (box.bottom - (stageHeight - padding));

        box = getBox(pinPx, pinPy, labelX, labelY);

        // Record final box and leader line segment to prevent subsequent collisions
        placedBoxes.push(box);
        placedLines.push({ x1: pinPx, y1: pinPy, x2: pinPx + labelX, y2: pinPy + labelY });

        offsets.set(placement.id, { x: labelX, y: labelY });
    };

    // Process clusters and assign safe offsets
    // Angularly-Sorted Clockwise Fan Layout for dense multi-marker clusters
    clusters.forEach(cluster => {
        if (cluster.length > 1) {
            // Calculate cluster centroid
            let sumX = 0, sumY = 0;
            cluster.forEach(p => {
                sumX += Number(p.x) * scaleX;
                sumY += Number(p.y) * scaleY;
            });
            const centroidX = sumX / cluster.length;
            const centroidY = sumY / cluster.length;

            // Sort cluster members strictly clockwise around the centroid
            const sortedCluster = [...cluster].sort((a, b) => {
                const ax = Number(a.x) * scaleX, ay = Number(a.y) * scaleY;
                const bx = Number(b.x) * scaleX, by = Number(b.y) * scaleY;
                return Math.atan2(ay - centroidY, ax - centroidX) - Math.atan2(by - centroidY, bx - centroidX);
            });

            // Position labels as close as possible in a clean clockwise fan order
            let clusterPlaced = false;
            const radiiTiers = [baseRadius, baseRadius + 18, baseRadius + 36, baseRadius + 55, baseRadius + 80];

            for (const radius of radiiTiers) {
                if (clusterPlaced) break;

                const tempOffsets = [];
                let hasClusterConflict = false;
                const padding = 15;
                const total = sortedCluster.length;
                const angleSpan = Math.min(Math.PI * 1.5, total * 0.4); // Controlled clockwise arc spread
                const startAngle = baseAngle - (angleSpan / 2);

                sortedCluster.forEach((placement, index) => {
                    const pinPx = Number(placement.x) * scaleX;
                    const pinPy = Number(placement.y) * scaleY;

                    // Assign sequential clockwise angles to preserve relative order without line crossings
                    const angle = startAngle + (total > 1 ? (index / (total - 1)) * angleSpan : 0);

                    const labelX = Math.cos(angle) * radius;
                    const labelY = Math.sin(angle) * radius;

                    const box = getBox(pinPx, pinPy, labelX, labelY);
                    const lineStart = { x: pinPx, y: pinPy };
                    const lineEnd = { x: pinPx + labelX, y: pinPy + labelY };

                    const outOfBounds =
                        box.left < padding ||
                        box.right > (stageWidth - padding) ||
                        box.top < padding ||
                        box.bottom > (stageHeight - padding);

                    if (outOfBounds || checkCollision(box, placement.id, lineStart, lineEnd)) {
                        hasClusterConflict = true;
                    }

                    tempOffsets.push({ placement, labelX, labelY, box, lineStart, lineEnd });
                });

                if (!hasClusterConflict) {
                    tempOffsets.forEach(item => {
                        placedBoxes.push(item.box);
                        placedLines.push({ x1: item.lineStart.x, y1: item.lineStart.y, x2: item.lineEnd.x, y2: item.lineEnd.y });
                        offsets.set(item.placement.id, { x: item.labelX, y: item.labelY });
                    });
                    clusterPlaced = true;
                }
            }

            // Ultimate fallback if all concentric tiers collided: place them individually via fan index
            if (!clusterPlaced) {
                sortedCluster.forEach((placement, index) => processIndividualMarker(placement, index));
            }
        } else {
            // Single isolated markers
            cluster.forEach(placement => processIndividualMarker(placement, 0));
        }
    });

    return offsets;
}

/**
 * Memoized wrapper that prevents recalculating heavy geometry loops
 * unless marker positions or blueprint dimensions change.
 */
export function getCachedOverlapOffsets(
    placements,
    threshold = 65,
    logicalWidth = 1600,
    logicalHeight = 1000,
    stageWidth = 800,
    stageHeight = 500,
    labelWidth = 135,
    labelHeight = 54
) {
    if (!placements || placements.length === 0) return new Map();

    // Sort placements by ID so array re-ordering never breaks the cache
    // Round coordinates to 1 decimal place to ignore sub-pixel floating-point jitter
    // Round stage dimensions to nearest integer to ignore 1px scrollbar/layout shifts
    const normalizedPlacements = [...placements]
        .filter(p => p.x !== null && p.y !== null)
        .sort((a, b) => Number(a.id) - Number(b.id))
        .map(p => ({
            id: p.id,
            x: Math.round(Number(p.x) * 10) / 10,
            y: Math.round(Number(p.y) * 10) / 10,
        }));

    const roundedStageWidth = Math.round(stageWidth);
    const roundedStageHeight = Math.round(stageHeight);

    const fingerprint = JSON.stringify(normalizedPlacements) +
                        `_${logicalWidth}_${logicalHeight}_${roundedStageWidth}_${roundedStageHeight}`;

    if (fingerprint === cachedFingerprint) {
        return cachedOffsets;
    }

    cachedOffsets = withOverlapOffsets(
        placements,
        threshold,
        logicalWidth,
        logicalHeight,
        stageWidth,
        stageHeight,
        labelWidth,
        labelHeight
    );
    cachedFingerprint = fingerprint;

    return cachedOffsets;
}

/**
 * Clears the overlap offset memoization cache.
 * Useful when switching blueprints, resetting state, or unmounting.
 */
export function clearOverlapCache() {
    cachedFingerprint = '';
    cachedOffsets.clear();
}
