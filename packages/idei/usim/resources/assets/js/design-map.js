(function (globalScope) {
    'use strict';

    const NODE_WIDTH = 230;
    const NODE_HEIGHT = 76;
    const GROUP_CARD_WIDTH = 240;
    const GROUP_CARD_HEIGHT = 82;
    const GRID_SIZE = 24;
    const NODE_PORTS = [
        { id: 'top-1', side: 'top', fx: 0.33, fy: 0, nx: 0, ny: -1 },
        { id: 'top-2', side: 'top', fx: 0.67, fy: 0, nx: 0, ny: -1 },
        { id: 'right-1', side: 'right', fx: 1, fy: 0.33, nx: 1, ny: 0 },
        { id: 'right-2', side: 'right', fx: 1, fy: 0.67, nx: 1, ny: 0 },
        { id: 'bottom-1', side: 'bottom', fx: 0.33, fy: 1, nx: 0, ny: 1 },
        { id: 'bottom-2', side: 'bottom', fx: 0.67, fy: 1, nx: 0, ny: 1 },
        { id: 'left-1', side: 'left', fx: 0, fy: 0.33, nx: -1, ny: 0 },
        { id: 'left-2', side: 'left', fx: 0, fy: 0.67, nx: -1, ny: 0 },
    ];
    const NODE_PORT_MAP = new Map(NODE_PORTS.map((p) => [p.id, p]));
    const SIDE_PORTS = {
        top: ['top-1', 'top-2'],
        right: ['right-1', 'right-2'],
        bottom: ['bottom-1', 'bottom-2'],
        left: ['left-1', 'left-2'],
    };
    const SIDE_OVERFLOW = {
        right: { neg: 'top-2', pos: 'bottom-2' },
        left: { neg: 'top-1', pos: 'bottom-1' },
        top: { neg: 'left-1', pos: 'right-1' },
        bottom: { neg: 'left-2', pos: 'right-2' },
    };

    function snapToGrid(value, gridSize = GRID_SIZE) {
        const size = Number(gridSize) || GRID_SIZE;
        return Math.round(Number(value) / size) * size;
    }

    function computeSliceAuxCardHeight(itemCount, hasFooter = false) {
        const count = Math.max(0, Number(itemCount) || 0);
        const visible = Math.min(count, 4);
        const listH = count > 0 ? (4 + visible * 16 + (count > 4 ? 16 : 0)) : 0;
        const footerH = hasFooter ? 26 : 0;
        return Math.max(128, 84 + listH + footerH);
    }

    function getNodePortPosition(node, portId) {
        const port = NODE_PORT_MAP.get(portId) || NODE_PORTS[2];
        const w = Number(node.width) || NODE_WIDTH;
        const h = Number(node.height) || NODE_HEIGHT;
        const x = Number(node.x) || 0;
        const y = Number(node.y) || 0;
        return {
            id: port.id,
            side: port.side,
            x: Math.round(x + w * port.fx),
            y: Math.round(y + h * port.fy),
            nx: port.nx,
            ny: port.ny,
        };
    }

    function computePortEdgePath(fromNode, toNode, sourcePortId, targetPortId) {
        const p1 = getNodePortPosition(fromNode, sourcePortId);
        const p2 = getNodePortPosition(toNode, targetPortId);
        const dist = Math.hypot(p2.x - p1.x, p2.y - p1.y);
        const offset = Math.max(44, Math.min(180, dist * 0.42));
        const cp1x = p1.x + p1.nx * offset;
        const cp1y = p1.y + p1.ny * offset;
        const cp2x = p2.x + p2.nx * offset;
        const cp2y = p2.y + p2.ny * offset;
        const d = `M ${p1.x} ${p1.y} C ${Math.round(cp1x)} ${Math.round(cp1y)}, ${Math.round(cp2x)} ${Math.round(cp2y)}, ${p2.x} ${p2.y}`;
        const mx = Math.round(0.125 * p1.x + 0.375 * cp1x + 0.375 * cp2x + 0.125 * p2.x);
        const my = Math.round(0.125 * p1.y + 0.375 * cp1y + 0.375 * cp2y + 0.125 * p2.y);
        return { d, mx, my, sourcePort: p1.id, targetPort: p2.id };
    }

    function determineEdgeSides(fromNode, toNode) {
        const w1 = Number(fromNode.width) || NODE_WIDTH;
        const h1 = Number(fromNode.height) || NODE_HEIGHT;
        const w2 = Number(toNode.width) || NODE_WIDTH;
        const h2 = Number(toNode.height) || NODE_HEIGHT;
        const fx = Number(fromNode.x) || 0;
        const fy = Number(fromNode.y) || 0;
        const tx = Number(toNode.x) || 0;
        const ty = Number(toNode.y) || 0;
        const cx1 = fx + w1 / 2;
        const cy1 = fy + h1 / 2;
        const cx2 = tx + w2 / 2;
        const cy2 = ty + h2 / 2;
        const dx = cx2 - cx1;
        const dy = cy2 - cy1;

        const gapDown = ty - (fy + h1);
        const gapUp = fy - (ty + h2);
        const gapRight = tx - (fx + w1);
        const gapLeft = fx - (tx + w2);

        if (gapDown > 12 && Math.abs(dx) < Math.max(w1, w2) * 0.85) {
            return { sourceSide: 'bottom', targetSide: 'top' };
        }
        if (gapUp > 12 && Math.abs(dx) < Math.max(w1, w2) * 0.85) {
            return { sourceSide: 'top', targetSide: 'bottom' };
        }
        if (gapRight >= -20) {
            return { sourceSide: 'right', targetSide: 'left' };
        }
        if (gapLeft >= -20) {
            return { sourceSide: 'left', targetSide: 'right' };
        }
        if (Math.abs(dy) * 2.2 > Math.abs(dx)) {
            return dy >= 0
                ? { sourceSide: 'bottom', targetSide: 'top' }
                : { sourceSide: 'top', targetSide: 'bottom' };
        }
        return dx >= 0
            ? { sourceSide: 'right', targetSide: 'left' }
            : { sourceSide: 'left', targetSide: 'right' };
    }

    function assignEdgePorts(displayNodes, displayEdges, portOverrides = {}) {
        const nodeMap = new Map((displayNodes || []).map((n) => [n.id, n]));
        const overrides = portOverrides && typeof portOverrides === 'object' ? portOverrides : {};
        const assignments = new Map();
        const usedCounts = new Map();
        const buckets = new Map();

        const getPortCount = (nodeId, portId) => usedCounts.get(`${nodeId}:${portId}`) || 0;
        const incPortCount = (nodeId, portId) => {
            const key = `${nodeId}:${portId}`;
            usedCounts.set(key, (usedCounts.get(key) || 0) + 1);
        };
        const getCenter = (node) => ({
            x: (Number(node.x) || 0) + (Number(node.width) || NODE_WIDTH) / 2,
            y: (Number(node.y) || 0) + (Number(node.height) || NODE_HEIGHT) / 2,
        });
        const addToBucket = (nodeId, side, entry) => {
            const key = `${nodeId}:${side}`;
            if (!buckets.has(key)) buckets.set(key, { nodeId, side, items: [] });
            buckets.get(key).items.push(entry);
        };

        (displayEdges || []).forEach((edge) => {
            const fromNode = nodeMap.get(edge.from);
            const toNode = nodeMap.get(edge.to);
            if (!fromNode || !toNode) return;

            const ov = overrides[edge.id] || {};
            const pinnedSource = NODE_PORT_MAP.has(ov.source_port)
                ? ov.source_port
                : (NODE_PORT_MAP.has(edge.source_port) ? edge.source_port : null);
            const pinnedTarget = NODE_PORT_MAP.has(ov.target_port)
                ? ov.target_port
                : (NODE_PORT_MAP.has(edge.target_port) ? edge.target_port : null);

            const rec = { sourcePort: pinnedSource, targetPort: pinnedTarget };
            assignments.set(edge.id, rec);

            if (pinnedSource) incPortCount(fromNode.id, pinnedSource);
            if (pinnedTarget) incPortCount(toNode.id, pinnedTarget);

            if (pinnedSource && pinnedTarget) return;

            const { sourceSide, targetSide } = determineEdgeSides(fromNode, toNode);
            const fc = getCenter(fromNode);
            const tc = getCenter(toNode);

            if (!pinnedSource) {
                addToBucket(fromNode.id, sourceSide, {
                    edgeId: edge.id,
                    isSource: true,
                    selfCenter: fc,
                    otherCenter: tc,
                });
            }
            if (!pinnedTarget) {
                addToBucket(toNode.id, targetSide, {
                    edgeId: edge.id,
                    isSource: false,
                    selfCenter: tc,
                    otherCenter: fc,
                });
            }
        });

        buckets.forEach(({ nodeId, side, items }) => {
            const isVerticalSide = side === 'top' || side === 'bottom';
            const axis = isVerticalSide ? 'x' : 'y';
            items.sort((a, b) => {
                const diff = a.otherCenter[axis] - b.otherCenter[axis];
                if (Math.abs(diff) > 0.5) return diff;
                return String(a.edgeId).localeCompare(String(b.edgeId));
            });

            const [p1, p2] = SIDE_PORTS[side];
            const setPort = (item, portId) => {
                const rec = assignments.get(item.edgeId);
                if (!rec) return;
                if (item.isSource) rec.sourcePort = portId;
                else rec.targetPort = portId;
                incPortCount(nodeId, portId);
            };

            if (items.length === 1) {
                const item = items[0];
                const c1 = getPortCount(nodeId, p1);
                const c2 = getPortCount(nodeId, p2);
                let chosen = p1;
                if (c2 < c1) chosen = p2;
                else if (c1 === c2 && item.otherCenter[axis] > item.selfCenter[axis] + 24) chosen = p2;
                setPort(item, chosen);
                return;
            }

            if (items.length === 2) {
                setPort(items[0], p1);
                setPort(items[1], p2);
                return;
            }

            const overflow = SIDE_OVERFLOW[side];
            let remaining = items.slice();

            if (remaining.length >= 3 && overflow) {
                const first = remaining[0];
                if (first.otherCenter[axis] < first.selfCenter[axis] - 20 && getPortCount(nodeId, overflow.neg) === 0) {
                    setPort(first, overflow.neg);
                    remaining = remaining.slice(1);
                }
            }
            if (remaining.length >= 3 && overflow) {
                const last = remaining[remaining.length - 1];
                if (last.otherCenter[axis] > last.selfCenter[axis] + 20 && getPortCount(nodeId, overflow.pos) === 0) {
                    setPort(last, overflow.pos);
                    remaining = remaining.slice(0, -1);
                }
            }

            remaining.forEach((item, idx) => {
                const targetPort = idx < Math.ceil(remaining.length / 2) ? p1 : p2;
                setPort(item, targetPort);
            });
        });

        return assignments;
    }
    const COLUMN_X = {
        screen: 60,
        request: 430,
        dto: 430,
        enum: 430,
        service: 810,
        provider: 1180,
        repository: 1560,
        datastore: 1940,
    };
    const LEGACY_COLUMN_X = {
        screen: 60,
        request: 400,
        dto: 400,
        enum: 400,
        service: 740,
        provider: 1080,
        repository: 1420,
        datastore: 1760,
    };

    function isVendorNode(node) {
        return Boolean(node && (node.origin === 'vendor' || node.meta?.origin === 'vendor'));
    }

    function isVendorDto(node) {
        return Boolean(node && node.type === 'dto' && isVendorNode(node));
    }

    function isVendorEnum(node) {
        return Boolean(node && node.type === 'enum' && isVendorNode(node));
    }

    function isAuxiliaryType(type) {
        return type === 'dto' || type === 'enum' || type === 'provider';
    }

    function toStudlySegment(segment) {
        const cleaned = String(segment || '').trim().replace(/[^A-Za-z0-9_\-\s]/g, '');
        if (!cleaned) return '';
        const parts = cleaned.split(/[\s\-_]+/).filter(Boolean);
        return parts.map((p) => p.charAt(0).toUpperCase() + p.slice(1)).join('');
    }

    function normalizeFolderName(raw) {
        const str = String(raw || '').trim().replace(/\\/g, '/');
        if (!str) return '';
        const rawSegments = str.split('/').map((s) => s.trim()).filter(Boolean);
        if (rawSegments.length === 0) return '';
        const normalized = [];
        for (const seg of rawSegments) {
            if (seg === '.' || seg === '..') return null;
            const studly = toStudlySegment(seg);
            if (!studly || !/^[A-Za-z][A-Za-z0-9_]*$/.test(studly)) {
                return null;
            }
            normalized.push(studly);
        }
        return normalized.join('/');
    }

    function findSimilarFolder(candidate, existingFolders = []) {
        const clean = normalizeFolderName(candidate);
        if (!clean) return null;
        const lower = clean.toLowerCase();
        const stripPlural = (s) => (s.length > 3 && s.endsWith('s') ? s.slice(0, -1) : s);
        const base = stripPlural(lower);

        for (const existing of existingFolders) {
            const exStr = typeof existing === 'string' ? existing : String(existing?.name || '');
            if (!exStr) continue;
            const exLower = exStr.toLowerCase();
            if (exLower === lower) {
                return { kind: 'exact', match: exStr };
            }
            if (stripPlural(exLower) === base) {
                return { kind: 'similar', match: exStr };
            }
        }
        return null;
    }

    function collectAvailableFolders(nodes = [], declaredFolders = [], options = {}) {
        const showTesting = options?.showTesting !== undefined ? Boolean(options.showTesting) : false;
        const map = new Map();

        const upsert = (folder, { declared = false, inc = 0 } = {}) => {
            const clean = String(folder || '').trim().replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
            if (!clean) return;
            const key = clean.toLowerCase();
            if (!map.has(key)) {
                map.set(key, { name: clean, count: 0, declared: false });
            }
            const entry = map.get(key);
            if (declared) entry.declared = true;
            entry.count += inc;
        };

        (declaredFolders || []).forEach((f) => upsert(f, { declared: true }));

        (nodes || []).forEach((n) => {
            if (!n || isVendorNode(n)) return;
            if (!showTesting && n.is_testing) return;
            if (!n.folder) return;
            upsert(n.folder, { inc: 1 });
        });

        return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
    }

    function composeArtifactName(folder, rawName) {
        const cleanName = String(rawName || '').trim().replace(/\\/g, '/').replace(/^\/+|\/+$/g, '');
        if (!cleanName) return '';
        const cleanFolder = normalizeFolderName(folder);
        if (!cleanFolder) return cleanName;
        if (cleanName.toLowerCase().startsWith(`${cleanFolder.toLowerCase()}/`)) {
            return cleanName;
        }
        return `${cleanFolder}/${cleanName}`;
    }

    function applyStudlySuffix(name, suffix) {
        if (!suffix) return name;
        if (name.toLowerCase().endsWith(suffix.toLowerCase())) {
            return name.slice(0, -suffix.length) + suffix;
        }
        return `${name}${suffix}`;
    }

    function buildArtifactPreview(kind, folder, rawName, extra = {}) {
        const composed = composeArtifactName(folder, rawName);
        if (!composed) {
            return { fullName: '', filePath: '', namespace: '' };
        }
        const rawSegments = composed.split('/').filter(Boolean);
        const rawLeaf = rawSegments.pop() || '';
        const dirSegments = rawSegments.map((s) => toStudlySegment(s) || s);
        const leafStudly = toStudlySegment(rawLeaf) || rawLeaf;
        const subDir = dirSegments.length > 0 ? `${dirSegments.join('/')}/` : '';
        const subNs = dirSegments.length > 0 ? `\\${dirSegments.join('\\')}` : '';

        if (kind === 'enum') {
            return {
                fullName: `${subDir}${leafStudly}`,
                filePath: `app/Enums/${subDir}${leafStudly}.php`,
                namespace: `App\\Enums${subNs}\\${leafStudly}`,
            };
        }
        if (kind === 'dto') {
            const cls = applyStudlySuffix(leafStudly, 'DTO');
            return {
                fullName: `${subDir}${leafStudly}`,
                filePath: `app/DTOs/${subDir}${cls}.php`,
                namespace: `App\\DTOs${subNs}\\${cls}`,
            };
        }
        if (kind === 'request') {
            const cls = applyStudlySuffix(leafStudly, 'Request');
            return {
                fullName: `${subDir}${leafStudly}`,
                filePath: `app/UI/Requests/${subDir}${cls}.php`,
                namespace: `App\\UI\\Requests${subNs}\\${cls}`,
            };
        }
        if (kind === 'service') {
            const cls = applyStudlySuffix(leafStudly, 'Service');
            return {
                fullName: `${subDir}${leafStudly}`,
                filePath: `app/Services/${subDir}${cls}.php`,
                namespace: `App\\Services${subNs}\\${cls}`,
            };
        }
        if (kind === 'repository') {
            const driver = String(extra?.driver || 'eloquent').toLowerCase();
            const prefix = { eloquent: 'Eloquent', file: 'PhpFile', session: 'Session', memory: 'InMemory' }[driver] || 'Eloquent';
            const cls = leafStudly.endsWith('Repository') ? leafStudly : `${prefix}${leafStudly}Repository`;
            return {
                fullName: `${subDir}${leafStudly}`,
                filePath: `app/Repositories/${subDir}${cls}.php`,
                namespace: `App\\Repositories${subNs}\\${cls}`,
            };
        }
        if (kind === 'crud') {
            const driver = String(extra?.driver || '').toLowerCase();
            const suffix = driver === 'eloquent'
                ? ' (+ Model, Migration, Seeder, DTO, Request, Service, Repo)'
                : ' (+ DTO, Request, Service, Repo)';
            return {
                fullName: `${subDir}${leafStudly}`,
                filePath: `app/UI/Screens/${subDir}${leafStudly}.php${suffix}`,
                namespace: `App\\UI\\Screens${subNs}\\${leafStudly}`,
            };
        }
        return {
            fullName: `${subDir}${leafStudly}`,
            filePath: `app/UI/Screens/${subDir}${leafStudly}.php`,
            namespace: `App\\UI\\Screens${subNs}\\${leafStudly}`,
        };
    }

    function slugifyEnumCase(input) {
        const ascii = String(input || '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .trim()
            .replace(/[^A-Za-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .toUpperCase();
        return ascii;
    }

    function suggestEnumValue(caseName, backingType = 'string', index = 0) {
        if (backingType === 'int') {
            return String(index + 1);
        }
        return slugifyEnumCase(caseName).toLowerCase();
    }

    const CRUD_FIELD_TYPE_GROUPS = [
        {
            label: 'Text & Contact',
            options: [
                { value: 'string', label: 'string — Short text' },
                { value: 'text', label: 'text — Multiline textarea' },
                { value: 'richtext', label: 'richtext — WYSIWYG HTML' },
                { value: 'email', label: 'email — Email address' },
                { value: 'password', label: 'password — Password' },
                { value: 'url', label: 'url — Website URL' },
                { value: 'tel', label: 'tel — Phone number' },
                { value: 'color', label: 'color — Color picker' },
            ],
        },
        {
            label: 'Numbers & Logic',
            options: [
                { value: 'int', label: 'int — Integer' },
                { value: 'float', label: 'float — Decimal' },
                { value: 'bool', label: 'bool — Checkbox' },
            ],
        },
        {
            label: 'Date & Time',
            options: [
                { value: 'date', label: 'date — Date (YYYY-MM-DD)' },
                { value: 'datetime', label: 'datetime — Date & Time' },
                { value: 'time', label: 'time — Time (HH:MM)' },
            ],
        },
        {
            label: 'Media & Labels',
            options: [
                { value: 'image', label: 'image — Image / Uploader' },
                { value: 'badge', label: 'badge — Read-only badge' },
                { value: 'pill', label: 'pill — Read-only pill' },
            ],
        },
        {
            label: 'Domain & Relations',
            options: [
                { value: 'enum', label: 'enum — BackedEnum Select' },
                { value: 'one', label: '1:N — BelongsTo Relation' },
                { value: 'many', label: 'M:N — BelongsToMany Relation' },
            ],
        },
    ];

    const CRUD_IMAGE_ASPECT_PRESETS = [
        { value: '', label: 'Free' },
        { value: '1:1', label: '1:1' },
        { value: '16:9', label: '16:9' },
        { value: '4:3', label: '4:3' },
        { value: '3:2', label: '3:2' },
        { value: '9:16', label: '9:16' },
        { value: '__custom__', label: 'Custom…' },
    ];

    const CRUD_PATTERN_PRESETS = [
        { value: '', label: 'None' },
        { value: '^[A-Z0-9-]+$', label: 'SKU / Code (A-Z, 0-9, -)' },
        { value: '^[a-z0-9-]+$', label: 'Slug (a-z, 0-9, -)' },
        { value: '^[A-Za-zÀ-ÿ\\s]+$', label: 'Letters & spaces' },
        { value: '^[0-9]+$', label: 'Digits only' },
        { value: '__custom__', label: 'Custom regex…' },
    ];

    function getCrudFieldTypeCapabilities(type) {
        const t = String(type || 'string').toLowerCase();
        const isStringInput = ['string', 'email', 'password', 'url', 'tel'].includes(t);
        const supportsNullable = t !== 'bool' && t !== 'many';
        const supportsDbIndex = !['image', 'badge', 'pill', 'many', 'bool', 'text', 'richtext'].includes(t);
        const supportsAspect = t === 'image';
        const supportsEnum = t === 'enum';
        const supportsRelation = t === 'one' || t === 'many';
        const hasAnyOptions = isStringInput || supportsDbIndex || supportsAspect || supportsEnum || supportsRelation;
        const autoOpenOptions = supportsAspect || supportsEnum || supportsRelation;

        return {
            isStringInput,
            supportsLength: isStringInput,
            supportsPattern: isStringInput,
            supportsNullable,
            supportsDbIndex,
            supportsAspect,
            supportsEnum,
            supportsRelation,
            hasAnyOptions,
            autoOpenOptions,
        };
    }

    function suggestFieldTypeFromName(rawName) {
        const snake = String(rawName || '')
            .trim()
            .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
            .toLowerCase();
        if (!snake) return null;
        if (['image', 'photo', 'avatar', 'thumbnail', 'cover', 'picture', 'logo'].some((k) => snake === k || snake.endsWith(`_${k}`))) {
            return 'image';
        }
        if (snake === 'email' || snake.endsWith('_email')) return 'email';
        if (snake === 'password' || snake.endsWith('_password')) return 'password';
        if (['website', 'url', 'homepage'].includes(snake) || snake.endsWith('_url')) return 'url';
        if (['phone', 'tel', 'mobile', 'telephone'].includes(snake) || snake.endsWith('_phone')) return 'tel';
        if (['color', 'hex_color', 'accent_color'].includes(snake) || snake.endsWith('_color')) return 'color';
        if (['description', 'notes', 'summary', 'bio', 'details'].includes(snake)) return 'text';
        if (['content', 'body'].includes(snake)) return 'richtext';
        if (snake.endsWith('_at') || snake === 'starts_at' || snake === 'ends_at') return 'datetime';
        if (snake.endsWith('_date') || snake === 'birth_date' || snake === 'published_at') return 'date';
        if (['active', 'enabled', 'published', 'featured', 'is_active'].includes(snake)) return 'bool';
        if (['price', 'amount', 'total', 'cost', 'budget', 'rate'].includes(snake)) return 'float';
        if (['stock', 'quantity', 'qty', 'count', 'age', 'order', 'position'].includes(snake)) return 'int';
        return null;
    }

    function suggestRelationFieldName(targetRef, relationType = 'one') {
        const clean = String(targetRef || '').trim().replace(/\\/g, '/');
        if (!clean) return '';
        const leaf = clean.split('/').pop() || '';
        const stripped = leaf.replace(/(LookupService|MasterDetailService|Service)$/i, '') || leaf;
        const camel = stripped.charAt(0).toLowerCase() + stripped.slice(1);
        if (!camel) return '';
        return relationType === 'many' ? `${camel}Ids` : `${camel}Id`;
    }

    function serializeCrudFieldRow(row) {
        const name = String(row?.name || '').trim();
        const type = String(row?.type || 'string').trim().toLowerCase();
        const caps = getCrudFieldTypeCapabilities(type);

        if (!name) {
            return { token: '', error: 'Field name is required.' };
        }
        if (!/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(name)) {
            return { token: '', error: `Invalid field name "${name}". Use a valid PHP identifier (letters, digits, underscores).` };
        }
        if (name.toLowerCase() === 'this') {
            return { token: '', error: 'Reserved field name "this" cannot be used.' };
        }

        let typeExpr = type;
        const modifiers = [];

        if (caps.supportsAspect) {
            const aspect = String(row?.aspect || '').trim();
            if (aspect) {
                const match = aspect.match(/^(\d+)\s*:\s*(\d+)$/);
                if (!match) {
                    return { token: '', error: `Field "${name}": invalid image aspect "${aspect}". Use W:H (e.g. 16:9).` };
                }
                const w = Number(match[1]);
                const h = Number(match[2]);
                if (w < 1 || w > 100 || h < 1 || h > 100) {
                    return { token: '', error: `Field "${name}": image aspect dimensions must be between 1 and 100.` };
                }
                typeExpr = `image(${w}:${h})`;
            }
        } else if (caps.supportsEnum) {
            const enumRef = String(row?.enumRef || '').trim();
            if (!enumRef) {
                return { token: '', error: `Field "${name}": select an Enum class.` };
            }
            typeExpr = `enum(${enumRef})`;
        } else if (caps.supportsRelation) {
            const target = String(row?.relationTarget || '').trim();
            if (!target) {
                return { token: '', error: `Field "${name}": select a related Model or Service.` };
            }
            typeExpr = `${type}(${target})`;
        } else if (caps.supportsLength) {
            const maxRaw = String(row?.maxLength ?? '').trim();
            const minRaw = String(row?.minLength ?? '').trim();
            let maxVal = null;
            let minVal = null;

            if (maxRaw !== '') {
                if (!/^\d+$/.test(maxRaw) || Number(maxRaw) < 1 || Number(maxRaw) > 65535) {
                    return { token: '', error: `Field "${name}": max length must be between 1 and 65535.` };
                }
                maxVal = Number(maxRaw);
                typeExpr = `${type}(${maxVal})`;
            }
            if (minRaw !== '') {
                if (!/^\d+$/.test(minRaw) || Number(minRaw) < 1 || Number(minRaw) > 65535) {
                    return { token: '', error: `Field "${name}": min length must be between 1 and 65535.` };
                }
                minVal = Number(minRaw);
                if (maxVal !== null && minVal > maxVal) {
                    return { token: '', error: `Field "${name}": min length (${minVal}) cannot exceed max length (${maxVal}).` };
                }
                modifiers.push(`min(${minVal})`);
            }
            const pattern = String(row?.pattern || '').trim();
            if (pattern !== '') {
                try {
                    new RegExp(pattern, 'u');
                } catch (_err) {
                    return { token: '', error: `Field "${name}": invalid regular expression "${pattern}".` };
                }
                modifiers.push(`pattern(${pattern})`);
            }
        }

        if (caps.supportsDbIndex) {
            if (row?.unique) modifiers.push('unique');
            if (row?.index) modifiers.push('index');
        }

        let expr = `${name}:${typeExpr}`;
        if (modifiers.length > 0) {
            expr += `:${modifiers.join(':')}`;
        }
        if (caps.supportsNullable && row?.nullable) {
            expr += '?';
        }

        return { token: expr, error: null };
    }

    function serializeCrudFieldsSpec(rows = []) {
        const tokens = [];
        const errors = [];
        const seen = new Set();

        (rows || []).forEach((row) => {
            const name = String(row?.name || '').trim();
            const isEmptyRow = !name && !row?.enumRef && !row?.relationTarget;
            if (isEmptyRow) return;

            const key = name.toLowerCase();
            if (name && seen.has(key)) {
                errors.push(`Duplicate field name "${name}".`);
                return;
            }
            if (name) seen.add(key);

            const { token, error } = serializeCrudFieldRow(row);
            if (error) {
                errors.push(error);
            } else if (token) {
                tokens.push(token);
            }
        });

        return {
            spec: tokens.join(','),
            errors,
        };
    }

    const SYNTHETIC_DATASTORE_ID_RE = /^datastore:(db:default|store:(files|session|memory))$/;

    function isSyntheticVendorOnly(node, allNodes = [], allEdges = [], options = {}) {
        if (!node || node.manual) return false;
        if (node.meta?.vendor_only === true) return true;

        const showTesting = options?.showTesting !== undefined ? Boolean(options.showTesting) : true;
        const byId = new Map((allNodes || []).map((n) => [n.id, n]));
        const edges = allEdges || [];

        if (node.type === 'provider' && (node.meta?.virtual || node.id === 'provider:usim_repositories')) {
            let hasNonDatastoreLink = false;
            let hasAppTarget = false;
            edges.forEach((e) => {
                if (e.from !== node.id && e.to !== node.id) return;
                const other = byId.get(e.from === node.id ? e.to : e.from);
                if (!other || other.type === 'datastore') return;
                if (!showTesting && other.is_testing) return;
                hasNonDatastoreLink = true;
                if (!isVendorNode(other)) hasAppTarget = true;
            });
            if (hasNonDatastoreLink || node.id === 'provider:usim_repositories') {
                return !hasAppTarget;
            }
            return false;
        }

        if (node.type === 'datastore' && (node.meta?.synthetic || SYNTHETIC_DATASTORE_ID_RE.test(String(node.id || '')))) {
            let hasAnyCaller = false;
            let hasAppCaller = false;
            edges.forEach((e) => {
                if (e.from !== node.id && e.to !== node.id) return;
                const other = byId.get(e.from === node.id ? e.to : e.from);
                if (!other || isAuxiliaryType(other.type) || other.type === 'datastore') return;
                if (!showTesting && other.is_testing) return;
                hasAnyCaller = true;
                if (!isVendorNode(other)) hasAppCaller = true;
            });
            if (hasAnyCaller && !hasAppCaller) {
                return true;
            }
        }

        return false;
    }

    function isNodeHiddenByVendorMode(node, allNodes = [], allEdges = [], vendorMode = 'all', showTesting = true) {
        if (!node) return true;
        if (isVendorDto(node) || isVendorEnum(node)) return true;
        if (!showTesting && node.is_testing) return true;
        if (vendorMode === 'hidden') {
            if (isVendorNode(node)) return true;
            if (isSyntheticVendorOnly(node, allNodes, allEdges, { showTesting })) return true;
        }
        return false;
    }

    function pickDefaultSliceDomain(domains) {
        const list = Array.isArray(domains) ? domains : [];
        if (list.includes('Core')) return 'Core';
        return list.find((d) => !SHARED_DOMAINS.has(d)) || list[0] || 'Core';
    }

    function parseSafeEditorScheme(url) {
        if (typeof url !== 'string') return null;
        const match = url.trim().match(/^([a-z][a-z0-9+.-]*):\/\//i);
        if (!match) return null;
        const scheme = match[1].toLowerCase();
        if (scheme === 'javascript' || scheme === 'data' || scheme === 'vbscript') return null;
        return scheme;
    }

    function launchEditorUrl(url) {
        if (!parseSafeEditorScheme(url)) return false;
        const a = document.createElement('a');
        a.href = url;
        a.style.display = 'none';
        document.body.appendChild(a);
        a.click();
        setTimeout(() => {
            a.remove();
        }, 1500);
        return true;
    }

    function computeEdgePath(fromNode, toNode, options = {}) {
        if (options && options.sourcePort && options.targetPort) {
            return computePortEdgePath(fromNode, toNode, options.sourcePort, options.targetPort);
        }

        const w1 = Number(fromNode.width) || NODE_WIDTH;
        const h1 = Number(fromNode.height) || NODE_HEIGHT;
        const w2 = Number(toNode.width) || NODE_WIDTH;
        const h2 = Number(toNode.height) || NODE_HEIGHT;

        const x1 = Number(fromNode.x) + w1;
        const y1 = Number(fromNode.y) + h1 / 2;
        const x2 = Number(toNode.x);
        const y2 = Number(toNode.y) + h2 / 2;

        if (x2 < x1 - 40) {
            const lx1 = Number(fromNode.x);
            const lx2 = Number(toNode.x) + w2;
            const dx = Math.max(60, Math.abs(lx2 - lx1) * 0.45);
            const d = `M ${lx1} ${y1} C ${lx1 - dx} ${y1}, ${lx2 + dx} ${y2}, ${lx2} ${y2}`;
            return {
                d,
                mx: (lx1 + lx2) / 2,
                my: (y1 + y2) / 2,
            };
        }

        const dx = Math.max(60, Math.abs(x2 - x1) * 0.45);
        const d = `M ${x1} ${y1} C ${x1 + dx} ${y1}, ${x2 - dx} ${y2}, ${x2} ${y2}`;
        return {
            d,
            mx: (x1 + x2) / 2,
            my: (y1 + y2) / 2,
        };
    }

    function filterGraph(nodes, edges, activeLayers, searchTerm, options = {}) {
        const opts = options || {};
        const vendorMode = opts.vendorMode || 'all';
        const showTesting = opts.showTesting !== undefined ? Boolean(opts.showTesting) : true;
        const query = String(searchTerm || '').trim().toLowerCase();

        const allNodes = nodes || [];
        const allEdges = edges || [];
        const byId = new Map(allNodes.map((n) => [n.id, n]));

        // Determine vendor nodes referenced directly by non-vendor, non-datastore app nodes.
        const referencedVendorIds = new Set();
        if (vendorMode === 'referenced') {
            allEdges.forEach((e) => {
                const a = byId.get(e.from);
                const b = byId.get(e.to);
                if (!a || !b) return;
                if (isVendorDto(a) || isVendorDto(b) || isVendorEnum(a) || isVendorEnum(b)) return;
                if (!showTesting && (a.is_testing || b.is_testing)) return;
                const aVendor = isVendorNode(a);
                const bVendor = isVendorNode(b);
                if (!aVendor && bVendor && a.type !== 'datastore') {
                    referencedVendorIds.add(b.id);
                } else if (aVendor && !bVendor && b.type !== 'datastore') {
                    referencedVendorIds.add(a.id);
                }
            });
        }

        const visibleNodes = allNodes.filter((n) => {
            if (!showTesting && n.is_testing) return false;
            if (isVendorDto(n) || isVendorEnum(n)) return false;
            if (activeLayers && !activeLayers.has(n.type)) return false;

            if (vendorMode === 'hidden' && (isVendorNode(n) || isSyntheticVendorOnly(n, allNodes, allEdges, { showTesting }))) {
                return false;
            }
            if (vendorMode === 'referenced' && isVendorNode(n) && !referencedVendorIds.has(n.id)) {
                return false;
            }

            if (!query) return true;
            const haystack = [
                n.label,
                n.subtitle,
                n.relative_file,
                n.type,
                n.folder,
                n.origin,
                ...(n.meta?.tables || []),
            ].filter(Boolean).join(' ').toLowerCase();
            return haystack.includes(query);
        });

        const visibleIds = new Set(visibleNodes.map((n) => n.id));
        const visibleEdges = allEdges.filter((e) => visibleIds.has(e.from) && visibleIds.has(e.to));
        return { nodes: visibleNodes, edges: visibleEdges };
    }

    function summarizeBundleLabel(bucket) {
        const labels = [];
        bucket.forEach((e) => {
            const lbl = String(e.label || e.kind || 'uses').trim();
            if (lbl && !labels.includes(lbl)) {
                labels.push(lbl);
            }
        });
        if (labels.length === 0) return `${bucket.length} relations`;
        const head = labels.slice(0, 2).join(', ');
        return `${head} (${bucket.length})`;
    }

    function buildDisplayGraph(nodes, edges, options = {}) {
        const opts = options || {};
        const groupByFolder = opts.groupByFolder !== undefined ? Boolean(opts.groupByFolder) : true;
        const groupState = opts.groupState || {};
        const autoCollapseMin = Number.isFinite(opts.autoCollapseMin) ? Number(opts.autoCollapseMin) : 2;

        const inputNodes = nodes || [];
        const inputEdges = edges || [];
        const nodeById = new Map(inputNodes.map((n) => [n.id, n]));
        const nodeToDisplayId = new Map();

        if (!groupByFolder) {
            inputNodes.forEach((n) => nodeToDisplayId.set(n.id, n.id));
            const displayEdges = inputEdges.map((e) => ({
                ...e,
                bundled: false,
                count: 1,
                underlyingEdges: [e],
                involvesVendor: isVendorNode(nodeById.get(e.from)) || isVendorNode(nodeById.get(e.to)),
            }));
            return {
                displayNodes: inputNodes.map((n) => ({ ...n })),
                displayEdges,
                groups: [],
                nodeToDisplayId,
            };
        }

        const buckets = new Map();
        const ungrouped = [];

        inputNodes.forEach((n) => {
            if (n.folder && n.group_id) {
                if (!buckets.has(n.group_id)) {
                    buckets.set(n.group_id, []);
                }
                buckets.get(n.group_id).push(n);
            } else {
                ungrouped.push(n);
            }
        });

        const displayNodes = [];
        const groups = [];
        const displayById = new Map();

        ungrouped.forEach((n) => {
            const copy = { ...n };
            displayNodes.push(copy);
            displayById.set(copy.id, copy);
            nodeToDisplayId.set(n.id, n.id);
        });

        buckets.forEach((members, groupId) => {
            const first = members[0];
            const explicit = groupState[groupId];
            const collapsed = typeof explicit?.collapsed === 'boolean'
                ? explicit.collapsed
                : members.length >= autoCollapseMin;
            const origin = first.origin || 'app';
            const type = first.type;
            const folder = first.folder;
            const memberIds = members.map((m) => m.id);

            let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
            members.forEach((m) => {
                minX = Math.min(minX, Number(m.x) || 0);
                minY = Math.min(minY, Number(m.y) || 0);
                maxX = Math.max(maxX, Number(m.x) || 0);
                maxY = Math.max(maxY, Number(m.y) || 0);
            });

            if (collapsed) {
                const gx = Number.isFinite(explicit?.x) ? Number(explicit.x) : minX;
                const gy = Number.isFinite(explicit?.y) ? Number(explicit.y) : minY;
                const plural = members.length === 1 ? type : `${type}s`;
                const pkgNode = {
                    id: groupId,
                    isGroup: true,
                    collapsed: true,
                    type,
                    origin,
                    folder,
                    label: folder,
                    subtitle: `${members.length} ${plural}`,
                    memberIds,
                    members,
                    x: gx,
                    y: gy,
                    width: GROUP_CARD_WIDTH,
                    height: GROUP_CARD_HEIGHT,
                    meta: {
                        origin,
                        folder,
                        count: members.length,
                    },
                };
                displayNodes.push(pkgNode);
                displayById.set(groupId, pkgNode);
                members.forEach((m) => nodeToDisplayId.set(m.id, groupId));
                groups.push({
                    id: groupId,
                    type,
                    origin,
                    folder,
                    collapsed: true,
                    memberIds,
                    members,
                    x: gx,
                    y: gy,
                    width: GROUP_CARD_WIDTH,
                    height: GROUP_CARD_HEIGHT,
                });
            } else {
                members.forEach((m) => {
                    const copy = { ...m };
                    displayNodes.push(copy);
                    displayById.set(copy.id, copy);
                    nodeToDisplayId.set(m.id, m.id);
                });
                const padX = 22;
                const padTop = 36;
                const padBottom = 18;
                groups.push({
                    id: groupId,
                    type,
                    origin,
                    folder,
                    collapsed: false,
                    memberIds,
                    members,
                    x: minX - padX,
                    y: minY - padTop,
                    width: (maxX + NODE_WIDTH) - minX + padX * 2,
                    height: (maxY + NODE_HEIGHT) - minY + padTop + padBottom,
                });
            }
        });

        const edgeBuckets = new Map();
        inputEdges.forEach((e) => {
            const from = nodeToDisplayId.get(e.from) || e.from;
            const to = nodeToDisplayId.get(e.to) || e.to;
            if (from === to) return;
            const key = `${from}-->${to}`;
            if (!edgeBuckets.has(key)) {
                edgeBuckets.set(key, []);
            }
            edgeBuckets.get(key).push(e);
        });

        const displayEdges = [];
        edgeBuckets.forEach((bucket, key) => {
            const first = bucket[0];
            const from = nodeToDisplayId.get(first.from) || first.from;
            const to = nodeToDisplayId.get(first.to) || first.to;
            const involvesVendor = isVendorNode(displayById.get(from))
                || isVendorNode(displayById.get(to))
                || bucket.some((e) => isVendorNode(nodeById.get(e.from)) || isVendorNode(nodeById.get(e.to)));

            if (bucket.length === 1) {
                displayEdges.push({
                    ...first,
                    from,
                    to,
                    bundled: false,
                    count: 1,
                    underlyingEdges: bucket,
                    involvesVendor,
                });
            } else {
                displayEdges.push({
                    id: `bundle:${key}`,
                    from,
                    to,
                    kind: 'bundle',
                    bundled: true,
                    count: bucket.length,
                    label: summarizeBundleLabel(bucket),
                    default_label: summarizeBundleLabel(bucket),
                    manual: bucket.some((e) => e.manual),
                    underlyingEdges: bucket,
                    involvesVendor,
                });
            }
        });

        return { displayNodes, displayEdges, groups, nodeToDisplayId };
    }

    function computeFocusSet(selectedNodeId, selectedGroupId, displayNodes, displayEdges, groups, options = {}) {
        const nodeIds = new Set();
        const groupIds = new Set();
        const edgeIds = new Set();
        const upstreamNodeIds = new Set();
        const downstreamNodeIds = new Set();
        const upstreamEdgeIds = new Set();
        const downstreamEdgeIds = new Set();

        if (!selectedNodeId && !selectedGroupId) {
            return {
                active: false,
                nodeIds,
                groupIds,
                edgeIds,
                upstreamNodeIds,
                downstreamNodeIds,
                upstreamEdgeIds,
                downstreamEdgeIds,
            };
        }

        const groupById = new Map((groups || []).map((g) => [g.id, g]));
        const memberToGroupId = new Map();
        (groups || []).forEach((g) => {
            (g.memberIds || []).forEach((mid) => memberToGroupId.set(mid, g.id));
        });

        const seedNodes = new Set();
        if (selectedGroupId) {
            const group = groupById.get(selectedGroupId);
            groupIds.add(selectedGroupId);
            if (group && group.collapsed) {
                seedNodes.add(selectedGroupId);
            } else if (group) {
                group.memberIds.forEach((mid) => seedNodes.add(mid));
            }
        } else if (selectedNodeId) {
            seedNodes.add(selectedNodeId);
            const gId = memberToGroupId.get(selectedNodeId);
            if (gId) groupIds.add(gId);
            if (groupById.has(selectedNodeId)) groupIds.add(selectedNodeId);
        }

        seedNodes.forEach((id) => nodeIds.add(id));

        const edges = displayEdges || [];
        if (options && options.transitive) {
            // Upstream BFS (incoming edges)
            const inQueue = Array.from(seedNodes);
            const inVisited = new Set(seedNodes);
            while (inQueue.length > 0) {
                const cur = inQueue.shift();
                edges.forEach((e) => {
                    if (e.to === cur) {
                        upstreamEdgeIds.add(e.id);
                        edgeIds.add(e.id);
                        if (!inVisited.has(e.from)) {
                            inVisited.add(e.from);
                            upstreamNodeIds.add(e.from);
                            nodeIds.add(e.from);
                            inQueue.push(e.from);
                        }
                    }
                });
            }

            // Downstream BFS (outgoing edges)
            const outQueue = Array.from(seedNodes);
            const outVisited = new Set(seedNodes);
            while (outQueue.length > 0) {
                const cur = outQueue.shift();
                edges.forEach((e) => {
                    if (e.from === cur) {
                        downstreamEdgeIds.add(e.id);
                        edgeIds.add(e.id);
                        if (!outVisited.has(e.to)) {
                            outVisited.add(e.to);
                            downstreamNodeIds.add(e.to);
                            nodeIds.add(e.to);
                            outQueue.push(e.to);
                        }
                    }
                });
            }
        } else {
            edges.forEach((e) => {
                if (seedNodes.has(e.from) || seedNodes.has(e.to)) {
                    edgeIds.add(e.id);
                    nodeIds.add(e.from);
                    nodeIds.add(e.to);
                    if (e.to && seedNodes.has(e.to) && !seedNodes.has(e.from)) {
                        upstreamNodeIds.add(e.from);
                        upstreamEdgeIds.add(e.id);
                    }
                    if (e.from && seedNodes.has(e.from) && !seedNodes.has(e.to)) {
                        downstreamNodeIds.add(e.to);
                        downstreamEdgeIds.add(e.id);
                    }
                }
            });
        }

        nodeIds.forEach((nid) => {
            const gId = memberToGroupId.get(nid);
            if (gId) groupIds.add(gId);
            if (groupById.has(nid)) groupIds.add(nid);
        });

        return {
            active: true,
            nodeIds,
            groupIds,
            edgeIds,
            upstreamNodeIds,
            downstreamNodeIds,
            upstreamEdgeIds,
            downstreamEdgeIds,
        };
    }

    const LAYER_DEFINITIONS = [
        { key: 'screen', index: 0, title: '1. Presentation', subtitle: 'Screens & Modals', x: 180, width: 280 },
        { key: 'request', index: 1, title: '2. Boundary', subtitle: 'UIRequests', x: 600, width: 260 },
        { key: 'service', index: 2, title: '3. Application', subtitle: 'Services & Actions', x: 1000, width: 280 },
        { key: 'repository', index: 3, title: '4. Persistence', subtitle: 'Repositories', x: 1420, width: 280 },
        { key: 'datastore', index: 4, title: '5. Data Stores', subtitle: 'DB, Files, Session, APIs', x: 1840, width: 260 },
    ];
    const LAYER_MAP = new Map(LAYER_DEFINITIONS.map((l) => [l.key, l]));
    const LANE_HEADER_WIDTH = 160;
    const STRUCTURED_NODE_HEIGHT = 82;
    const STRUCTURED_NODE_GAP = 14;
    const DRIVER_FOLDERS = new Set(['eloquent', 'file', 'memory', 'session', 'cache']);
    const SHARED_DOMAINS = new Set(['Shared Persistence', 'Shared Infrastructure', 'Shared Data']);

    function getRawDomain(node) {
        if (!node) return 'Core';
        const folder = String(node.folder || '').trim();
        if (!folder) return 'Core';
        return folder.split('/')[0] || 'Core';
    }

    function resolveNodeDomain(node, allNodes = [], allEdges = [], options = {}) {
        if (!node) return 'Core';
        const vendorMode = options?.vendorMode || 'all';
        const showTesting = options?.showTesting !== undefined ? Boolean(options.showTesting) : true;
        const byId = new Map(
            (allNodes || [])
                .filter((n) => !isNodeHiddenByVendorMode(n, allNodes, allEdges, vendorMode, showTesting))
                .map((n) => [n.id, n]),
        );

        if (node.type === 'datastore') {
            const callers = (allEdges || [])
                .filter((e) => e.to === node.id)
                .map((e) => byId.get(e.from))
                .filter((n) => n && !isAuxiliaryType(n.type) && n.type !== 'datastore');
            const callerDomains = new Set();
            callers.forEach((c) => {
                const folder = String(c.folder || '').trim().split('/')[0];
                if (folder && !DRIVER_FOLDERS.has(folder.toLowerCase())) {
                    callerDomains.add(folder);
                }
            });
            if (callerDomains.size === 1) {
                return Array.from(callerDomains)[0];
            }
            return 'Shared Infrastructure';
        }

        if (node.type === 'repository') {
            const folderTop = String(node.folder || '').trim().split('/')[0] || '';
            if (folderTop && DRIVER_FOLDERS.has(folderTop.toLowerCase())) {
                const callers = (allEdges || [])
                    .filter((e) => e.to === node.id)
                    .map((e) => byId.get(e.from))
                    .filter((n) => n && !isAuxiliaryType(n.type) && n.type !== 'repository');
                const callerDomains = new Set(callers.map((c) => getRawDomain(c)).filter((d) => !SHARED_DOMAINS.has(d)));
                if (callerDomains.size === 1) {
                    return Array.from(callerDomains)[0];
                }
                return 'Shared Persistence';
            }
        }

        return getRawDomain(node);
    }

    function computeContractsMetadata(allNodes, allEdges, options = {}) {
        const vendorMode = options?.vendorMode || 'all';
        const showTesting = options?.showTesting !== undefined ? Boolean(options.showTesting) : true;
        const nodes = (allNodes || []).filter((n) => !isNodeHiddenByVendorMode(n, allNodes, allEdges, vendorMode, showTesting));
        const edges = allEdges || [];
        const byId = new Map(nodes.map((n) => [n.id, n]));
        const nodeContracts = new Map();

        const ensure = (id) => {
            if (!nodeContracts.has(id)) {
                nodeContracts.set(id, { dtos: [], enums: [], providers: [], _dtoIds: new Set(), _enumIds: new Set(), _provIds: new Set() });
            }
            return nodeContracts.get(id);
        };

        edges.forEach((e) => {
            const a = byId.get(e.from);
            const b = byId.get(e.to);
            if (!a || !b) return;

            if (b.type === 'dto' && a.type !== 'dto') {
                const entry = ensure(a.id);
                if (!entry._dtoIds.has(b.id)) {
                    entry._dtoIds.add(b.id);
                    entry.dtos.push(b);
                }
            } else if (a.type === 'dto' && b.type !== 'dto') {
                const entry = ensure(b.id);
                if (!entry._dtoIds.has(a.id)) {
                    entry._dtoIds.add(a.id);
                    entry.dtos.push(a);
                }
            }

            if (b.type === 'enum' && a.type !== 'enum') {
                const entry = ensure(a.id);
                if (!entry._enumIds.has(b.id)) {
                    entry._enumIds.add(b.id);
                    entry.enums.push(b);
                }
            } else if (a.type === 'enum' && b.type !== 'enum') {
                const entry = ensure(b.id);
                if (!entry._enumIds.has(a.id)) {
                    entry._enumIds.add(a.id);
                    entry.enums.push(a);
                }
            }

            if (a.type === 'provider' && b.type !== 'provider') {
                const entry = ensure(b.id);
                if (!entry._provIds.has(a.id)) {
                    entry._provIds.add(a.id);
                    entry.providers.push(a);
                }
            } else if (b.type === 'provider' && a.type !== 'provider') {
                const entry = ensure(a.id);
                if (!entry._provIds.has(b.id)) {
                    entry._provIds.add(b.id);
                    entry.providers.push(b);
                }
            }
        });

        // Clean internal sets
        const cleanContracts = new Map();
        nodeContracts.forEach((val, key) => {
            val.dtos.sort((x, y) => String(x.label).localeCompare(String(y.label)));
            val.enums.sort((x, y) => String(x.label).localeCompare(String(y.label)));
            val.providers.sort((x, y) => String(x.label).localeCompare(String(y.label)));
            cleanContracts.set(key, { dtos: val.dtos, enums: val.enums, providers: val.providers });
        });

        const edgeSharedDtos = new Map();
        edges.forEach((e) => {
            const a = byId.get(e.from);
            const b = byId.get(e.to);
            if (!a || !b || isAuxiliaryType(a.type) || isAuxiliaryType(b.type)) return;
            const cA = cleanContracts.get(a.id);
            const cB = cleanContracts.get(b.id);
            if (!cA || !cB || cA.dtos.length === 0 || cB.dtos.length === 0) return;
            const bSet = new Set(cB.dtos.map((d) => d.id));
            const shared = cA.dtos.filter((d) => bSet.has(d.id)).map((d) => d.label);
            if (shared.length > 0) {
                edgeSharedDtos.set(`${e.from}-->${e.to}`, shared);
            }
        });

        return { nodeContracts: cleanContracts, edgeSharedDtos };
    }

    function isLayerSkipEdge(fromNode, toNode, edge) {
        if (!fromNode || !toNode || !edge) return false;
        if (edge.manual || edge.kind === 'manual' || edge.kind === 'extends') return false;
        return fromNode.type === 'screen' && (toNode.type === 'repository' || toNode.type === 'datastore');
    }

    function computeOrthogonalEdgePath(fromNode, toNode, options = {}) {
        const opts = options || {};
        const w1 = Number(fromNode.width) || NODE_WIDTH;
        const h1 = Number(fromNode.height) || NODE_HEIGHT;
        const w2 = Number(toNode.width) || NODE_WIDTH;
        const h2 = Number(toNode.height) || NODE_HEIGHT;
        const channelOffset = Number(opts.channelOffset) || 0;

        const fx = Number(fromNode.x) || 0;
        const fy = Number(fromNode.y) || 0;
        const tx = Number(toNode.x) || 0;
        const ty = Number(toNode.y) || 0;

        const y1 = fy + h1 / 2;
        const y2 = ty + h2 / 2;

        // Auxiliary Vertical Slice edges (vertical drop/rise between upper cards & bottom panels)
        if (Number.isFinite(opts.auxLaneY)) {
            const laneY = Number(opts.auxLaneY);
            const fromIsUpper = fy < ty;
            const startX = fx + w1 / 2;
            const startY = fromIsUpper ? fy + h1 : fy;
            const endX = tx + w2 / 2;
            const endY = fromIsUpper ? ty : ty + h2;
            const dx = endX - startX;
            const v1 = laneY - startY;
            const v2 = endY - laneY;
            if (Math.abs(dx) < 2) {
                return { d: `M ${startX} ${startY} L ${endX} ${endY}`, mx: startX, my: laneY };
            }
            const r = Math.min(10, Math.abs(dx) / 2, Math.abs(v1) / 2, Math.abs(v2) / 2);
            const sgnX = dx >= 0 ? 1 : -1;
            const sgnV1 = v1 >= 0 ? 1 : -1;
            const sgnV2 = v2 >= 0 ? 1 : -1;
            const d = `M ${startX} ${startY} L ${startX} ${laneY - sgnV1 * r} Q ${startX} ${laneY} ${startX + sgnX * r} ${laneY} L ${endX - sgnX * r} ${laneY} Q ${endX} ${laneY} ${endX} ${laneY + sgnV2 * r} L ${endX} ${endY}`;
            return { d, mx: (startX + endX) / 2, my: laneY };
        }

        // Skip-column forward bypass corridor above intermediate cards
        if (Number.isFinite(opts.bypassY) && tx > fx + w1 + 20) {
            const x1 = fx + w1;
            const x2 = tx;
            const bypassY = Number(opts.bypassY);
            const gutterOffset = Number(opts.gutterOffset) || 0;
            const outX = x1 + 22 + gutterOffset;
            const inX = x2 - 22 - gutterOffset;
            if (inX > outX + 10) {
                const sgnUp = bypassY < y1 ? -1 : 1;
                const sgnDown = y2 > bypassY ? 1 : -1;
                const rOut = Math.min(10, Math.abs(outX - x1) / 2, Math.abs(bypassY - y1) / 2);
                const rIn = Math.min(10, Math.abs(x2 - inX) / 2, Math.abs(y2 - bypassY) / 2);
                const rTop = Math.min(10, (inX - outX) / 2, Math.abs(bypassY - y1) / 2, Math.abs(y2 - bypassY) / 2);
                const d = [
                    `M ${x1} ${y1}`,
                    `L ${outX - rOut} ${y1}`,
                    `Q ${outX} ${y1} ${outX} ${y1 + sgnUp * rOut}`,
                    `L ${outX} ${bypassY - sgnUp * rTop}`,
                    `Q ${outX} ${bypassY} ${outX + rTop} ${bypassY}`,
                    `L ${inX - rTop} ${bypassY}`,
                    `Q ${inX} ${bypassY} ${inX} ${bypassY + sgnDown * rTop}`,
                    `L ${inX} ${y2 - sgnDown * rIn}`,
                    `Q ${inX} ${y2} ${inX + rIn} ${y2}`,
                    `L ${x2} ${y2}`,
                ].join(' ');
                return { d, mx: (outX + inX) / 2, my: bypassY };
            }
        }

        // Same column: compact right-side bracket arc outside the column
        if (Math.abs(fx - tx) < 40) {
            const x1 = fx + w1;
            const x2 = tx + w2;
            const arcX = Math.max(x1, x2) + 28 + Math.abs(channelOffset);
            const dy = y2 - y1;
            const r = Math.min(10, Math.abs(dy) / 2);
            const sgn = dy >= 0 ? 1 : -1;
            if (Math.abs(dy) < 2) {
                return { d: `M ${x1} ${y1} L ${arcX} ${y1} L ${x2} ${y2}`, mx: arcX, my: y1 };
            }
            const d = `M ${x1} ${y1} L ${arcX - r} ${y1} Q ${arcX} ${y1} ${arcX} ${y1 + sgn * r} L ${arcX} ${y2 - sgn * r} Q ${arcX} ${y2} ${arcX - r} ${y2} L ${x2} ${y2}`;
            return { d, mx: arcX, my: (y1 + y2) / 2 };
        }

        // Forward left-to-right stepped Manhattan path
        const x1 = fx + w1;
        const x2 = tx;
        if (x2 > x1 + 20) {
            const span = x2 - x1;
            const rawMid = x1 + span * 0.5 + channelOffset;
            const midX = Math.max(x1 + 18, Math.min(x2 - 18, rawMid));
            const dy = y2 - y1;
            if (Math.abs(dy) < 4) {
                return { d: `M ${x1} ${y1} L ${x2} ${y2}`, mx: midX, my: (y1 + y2) / 2 };
            }
            const r = Math.min(12, Math.abs(dy) / 2, Math.abs(midX - x1) / 2, Math.abs(x2 - midX) / 2);
            const sgn = dy >= 0 ? 1 : -1;
            const d = `M ${x1} ${y1} L ${midX - r} ${y1} Q ${midX} ${y1} ${midX} ${y1 + sgn * r} L ${midX} ${y2 - sgn * r} Q ${midX} ${y2} ${midX + r} ${y2} L ${x2} ${y2}`;
            return { d, mx: midX, my: (y1 + y2) / 2 };
        }

        // Backward edge: route cleanly underneath or above cards via a detour channel
        const lx1 = fx;
        const lx2 = tx + w2;
        const goingUp = y2 < y1;
        const detourY = goingUp
            ? Math.min(fy, ty) - 22 - Math.abs(channelOffset) * 0.5
            : Math.max(fy + h1, ty + h2) + 22 + Math.abs(channelOffset) * 0.5;
        const outX = lx1 - 24;
        const inX = lx2 + 24;
        const d = `M ${lx1} ${y1} L ${outX} ${y1} L ${outX} ${detourY} L ${inX} ${detourY} L ${inX} ${y2} L ${lx2} ${y2}`;
        return { d, mx: (outX + inX) / 2, my: detourY };
    }

    function computeLayeredMatrixLayout(nodes, edges, options = {}) {
        const opts = options || {};
        const groupByFolder = opts.groupByFolder !== undefined ? Boolean(opts.groupByFolder) : true;
        const groupState = opts.groupState || {};
        const collapsedLanes = opts.collapsedLanes || {};
        const autoCollapseMin = Number.isFinite(opts.autoCollapseMin) ? Number(opts.autoCollapseMin) : 3;
        const includeAuxiliaryLayers = Boolean(opts.includeAuxiliaryLayers);
        const vendorMode = opts.vendorMode || 'all';
        const showTesting = opts.showTesting !== undefined ? Boolean(opts.showTesting) : true;
        const allNodes = Array.isArray(opts.allNodes) ? opts.allNodes : (nodes || []);
        const allEdges = Array.isArray(opts.allEdges) ? opts.allEdges : (edges || []);

        const contracts = computeContractsMetadata(allNodes, allEdges, { vendorMode, showTesting });
        const execLayers = LAYER_DEFINITIONS;
        const execLayerSet = new Set(execLayers.map((l) => l.key));

        const inputNodes = (nodes || []).filter((n) => {
            if (!n) return false;
            if (isNodeHiddenByVendorMode(n, allNodes, allEdges, vendorMode, showTesting)) return false;
            if (isAuxiliaryType(n.type)) {
                return includeAuxiliaryLayers;
            }
            return execLayerSet.has(n.type);
        });

        const nodeById = new Map(inputNodes.map((n) => [n.id, n]));
        const domainByNodeId = new Map();
        inputNodes.forEach((n) => {
            domainByNodeId.set(n.id, resolveNodeDomain(n, allNodes, allEdges, { vendorMode, showTesting }));
        });

        // Order swimlanes: Core first, then app domains, then vendor-only domains, then shared persistence/infrastructure
        const laneBuckets = new Map();
        inputNodes.forEach((n) => {
            if (!execLayerSet.has(n.type)) return;
            const domain = domainByNodeId.get(n.id) || 'Core';
            if (!laneBuckets.has(domain)) {
                laneBuckets.set(domain, {
                    key: domain,
                    label: domain,
                    nodes: [],
                    hasApp: false,
                    hasVendor: false,
                    isShared: SHARED_DOMAINS.has(domain),
                    byLayer: new Map(),
                });
            }
            const bucket = laneBuckets.get(domain);
            bucket.nodes.push(n);
            if (isVendorNode(n)) bucket.hasVendor = true;
            else bucket.hasApp = true;
            if (!bucket.byLayer.has(n.type)) bucket.byLayer.set(n.type, []);
            bucket.byLayer.get(n.type).push(n);
        });

        const sortedLaneKeys = Array.from(laneBuckets.keys()).sort((a, b) => {
            const rank = (k) => {
                const bkt = laneBuckets.get(k);
                if (k === 'Core' && bkt.hasApp) return 0;
                if (bkt.isShared) return k === 'Shared Persistence' ? 3 : 4;
                if (bkt.hasApp) return 1;
                return 2;
            };
            const ra = rank(a);
            const rb = rank(b);
            if (ra !== rb) return ra - rb;
            return a.localeCompare(b);
        });

        const displayNodes = [];
        const groups = [];
        const lanes = [];
        const nodeToDisplayId = new Map();
        const displayById = new Map();
        const displayLaneMap = new Map();
        const displayTypeMap = new Map();

        const layerCounts = new Map(execLayers.map((l) => [l.key, 0]));
        inputNodes.forEach((n) => {
            if (layerCounts.has(n.type)) {
                layerCounts.set(n.type, (layerCounts.get(n.type) || 0) + 1);
            }
        });

        const startX = 0;
        const lastCol = execLayers[execLayers.length - 1];
        const totalWidth = lastCol.x + lastCol.width + 40;
        let cursorY = 92;
        const laneGap = 16;

        sortedLaneKeys.forEach((laneKey, laneIdx) => {
            const bucket = laneBuckets.get(laneKey);
            const isCollapsed = Boolean(collapsedLanes[laneKey]);
            const laneCountsByLayer = {};
            execLayers.forEach((l) => {
                laneCountsByLayer[l.key] = (bucket.byLayer.get(l.key) || []).length;
            });

            if (isCollapsed) {
                const laneHeight = 64;
                const laneSummaryId = `lane:${laneKey}`;
                const laneObj = {
                    key: laneKey,
                    label: bucket.label,
                    index: laneIdx,
                    x: startX,
                    y: cursorY,
                    width: totalWidth,
                    height: laneHeight,
                    headerWidth: LANE_HEADER_WIDTH,
                    collapsed: true,
                    nodeCount: bucket.nodes.length,
                    hasApp: bucket.hasApp,
                    hasVendor: bucket.hasVendor,
                    vendorOnly: !bucket.hasApp && bucket.hasVendor,
                    isShared: bucket.isShared,
                    countsByLayer: laneCountsByLayer,
                    memberIds: bucket.nodes.map((m) => m.id),
                };
                lanes.push(laneObj);
                bucket.nodes.forEach((m) => {
                    nodeToDisplayId.set(m.id, laneSummaryId);
                });
                cursorY += laneHeight + laneGap;
                return;
            }

            // Count intra-lane forward skip-column edges so we reserve a clean upper corridor
            const laneMemberIds = new Set(bucket.nodes.map((m) => m.id));
            const laneSkipPairs = new Set();
            (edges || []).forEach((e) => {
                if (!laneMemberIds.has(e.from) || !laneMemberIds.has(e.to)) return;
                const fn = nodeById.get(e.from);
                const tn = nodeById.get(e.to);
                if (!fn || !tn) return;
                const fi = LAYER_MAP.get(fn.type)?.index ?? -1;
                const ti = LAYER_MAP.get(tn.type)?.index ?? -1;
                if (ti - fi > 1) {
                    laneSkipPairs.add(`${e.from}-->${e.to}`);
                }
            });
            const skipCorridor = laneSkipPairs.size > 0 ? 18 + Math.min(laneSkipPairs.size, 4) * 18 : 0;

            const padTop = 18 + skipCorridor;
            const padBottom = 18;
            let maxCellHeight = STRUCTURED_NODE_HEIGHT;

            // First pass: build cell items & measure heights
            const cellLayouts = new Map();
            execLayers.forEach((layer) => {
                const members = (bucket.byLayer.get(layer.key) || []).slice()
                    .sort((a, b) => {
                        const va = isVendorNode(a) ? 1 : 0;
                        const vb = isVendorNode(b) ? 1 : 0;
                        if (va !== vb) return va - vb;
                        return String(a.label).localeCompare(String(b.label));
                    });
                if (members.length === 0) return;

                const cellItems = [];
                if (groupByFolder) {
                    const folderBuckets = new Map();
                    const ungrouped = [];
                    members.forEach((m) => {
                        if (m.folder && m.group_id) {
                            if (!folderBuckets.has(m.group_id)) folderBuckets.set(m.group_id, []);
                            folderBuckets.get(m.group_id).push(m);
                        } else {
                            ungrouped.push(m);
                        }
                    });

                    ungrouped.forEach((m) => cellItems.push({ kind: 'node', node: m }));
                    folderBuckets.forEach((gMembers, gId) => {
                        const explicit = groupState[gId];
                        const collapsed = typeof explicit?.collapsed === 'boolean'
                            ? explicit.collapsed
                            : gMembers.length >= autoCollapseMin;
                        if (collapsed && gMembers.length > 1) {
                            cellItems.push({ kind: 'group-collapsed', groupId: gId, members: gMembers });
                        } else if (gMembers.length > 1) {
                            cellItems.push({ kind: 'group-expanded', groupId: gId, members: gMembers });
                        } else {
                            cellItems.push({ kind: 'node', node: gMembers[0] });
                        }
                    });
                } else {
                    members.forEach((m) => cellItems.push({ kind: 'node', node: m }));
                }

                let cellH = 0;
                cellItems.forEach((item, idx) => {
                    if (idx > 0) cellH += STRUCTURED_NODE_GAP;
                    if (item.kind === 'node') {
                        cellH += STRUCTURED_NODE_HEIGHT;
                    } else if (item.kind === 'group-collapsed') {
                        cellH += 88;
                    } else {
                        const rows = item.members.length;
                        cellH += 30 + rows * STRUCTURED_NODE_HEIGHT + Math.max(0, rows - 1) * 10 + 12;
                    }
                });
                if (cellH > maxCellHeight) maxCellHeight = cellH;
                cellLayouts.set(layer.key, { layer, cellItems, cellH });
            });

            const laneHeight = maxCellHeight + padTop + padBottom;

            // Second pass: place nodes inside each cell vertically centered
            cellLayouts.forEach(({ layer, cellItems, cellH }) => {
                const colCenterX = layer.x + (layer.width - NODE_WIDTH) / 2;
                let cellY = cursorY + padTop + Math.max(0, (maxCellHeight - cellH) / 2);

                cellItems.forEach((item, idx) => {
                    if (idx > 0) cellY += STRUCTURED_NODE_GAP;

                    if (item.kind === 'node') {
                        const m = item.node;
                        const contractInfo = contracts.nodeContracts.get(m.id) || { dtos: [], providers: [] };
                        const copy = {
                            ...m,
                            domain: laneKey,
                            x: Math.round(colCenterX),
                            y: Math.round(cellY),
                            width: NODE_WIDTH,
                            height: STRUCTURED_NODE_HEIGHT,
                            contracts: contractInfo,
                        };
                        displayNodes.push(copy);
                        displayById.set(copy.id, copy);
                        nodeToDisplayId.set(m.id, m.id);
                        displayLaneMap.set(copy.id, laneKey);
                        displayTypeMap.set(copy.id, m.type);
                        cellY += STRUCTURED_NODE_HEIGHT;
                    } else if (item.kind === 'group-collapsed') {
                        const gMembers = item.members;
                        const first = gMembers[0];
                        const gx = Math.round(layer.x + (layer.width - GROUP_CARD_WIDTH) / 2);
                        const gy = Math.round(cellY);
                        const plural = gMembers.length === 1 ? first.type : `${first.type}s`;
                        const pkgNode = {
                            id: item.groupId,
                            isGroup: true,
                            collapsed: true,
                            type: first.type,
                            origin: first.origin || 'app',
                            folder: first.folder,
                            domain: laneKey,
                            label: first.folder,
                            subtitle: `${gMembers.length} ${plural}`,
                            memberIds: gMembers.map((gm) => gm.id),
                            members: gMembers,
                            x: gx,
                            y: gy,
                            width: GROUP_CARD_WIDTH,
                            height: 88,
                            meta: { origin: first.origin || 'app', folder: first.folder, count: gMembers.length },
                        };
                        displayNodes.push(pkgNode);
                        displayById.set(item.groupId, pkgNode);
                        displayLaneMap.set(item.groupId, laneKey);
                        displayTypeMap.set(item.groupId, first.type);
                        gMembers.forEach((gm) => nodeToDisplayId.set(gm.id, item.groupId));
                        groups.push({
                            id: item.groupId,
                            type: first.type,
                            origin: first.origin || 'app',
                            folder: first.folder,
                            domain: laneKey,
                            collapsed: true,
                            memberIds: pkgNode.memberIds,
                            members: gMembers,
                            x: gx,
                            y: gy,
                            width: GROUP_CARD_WIDTH,
                            height: 88,
                        });
                        cellY += 88;
                    } else {
                        const gMembers = item.members;
                        const first = gMembers[0];
                        const frameX = Math.round(layer.x + 10);
                        const frameW = layer.width - 20;
                        const frameY = Math.round(cellY);
                        const frameTop = 30;
                        let memberY = frameY + frameTop;
                        gMembers.forEach((gm, mi) => {
                            if (mi > 0) memberY += 10;
                            const contractInfo = contracts.nodeContracts.get(gm.id) || { dtos: [], providers: [] };
                            const copy = {
                                ...gm,
                                domain: laneKey,
                                x: Math.round(colCenterX),
                                y: Math.round(memberY),
                                width: NODE_WIDTH,
                                height: STRUCTURED_NODE_HEIGHT,
                                contracts: contractInfo,
                            };
                            displayNodes.push(copy);
                            displayById.set(copy.id, copy);
                            nodeToDisplayId.set(gm.id, gm.id);
                            displayLaneMap.set(copy.id, laneKey);
                            displayTypeMap.set(copy.id, gm.type);
                            memberY += STRUCTURED_NODE_HEIGHT;
                        });
                        const frameH = memberY - frameY + 12;
                        groups.push({
                            id: item.groupId,
                            type: first.type,
                            origin: first.origin || 'app',
                            folder: first.folder,
                            domain: laneKey,
                            collapsed: false,
                            memberIds: gMembers.map((gm) => gm.id),
                            members: gMembers,
                            x: frameX,
                            y: frameY,
                            width: frameW,
                            height: frameH,
                        });
                        cellY = frameY + frameH;
                    }
                });
            });

            lanes.push({
                key: laneKey,
                label: bucket.label,
                index: laneIdx,
                x: startX,
                y: cursorY,
                width: totalWidth,
                height: laneHeight,
                headerWidth: LANE_HEADER_WIDTH,
                collapsed: false,
                nodeCount: bucket.nodes.length,
                hasApp: bucket.hasApp,
                hasVendor: bucket.hasVendor,
                vendorOnly: !bucket.hasApp && bucket.hasVendor,
                isShared: bucket.isShared,
                corridorTopY: skipCorridor > 0 ? cursorY + 14 : null,
                countsByLayer: laneCountsByLayer,
                memberIds: bucket.nodes.map((m) => m.id),
            });

            cursorY += laneHeight + laneGap;
        });

        // Optional auxiliary rail (DTOs / Enums / Providers) if enabled inside Layered view
        let contractsRail = null;
        if (includeAuxiliaryLayers) {
            const auxNodes = (nodes || []).filter((n) => n && !isVendorDto(n) && !isVendorEnum(n) && isAuxiliaryType(n.type));
            if (auxNodes.length > 0) {
                const railY = cursorY + 24;
                const railPadTop = 44;
                const cols = Math.max(4, Math.floor((totalWidth - 40) / (NODE_WIDTH + 16)));
                auxNodes.forEach((n, idx) => {
                    const r = Math.floor(idx / cols);
                    const c = idx % cols;
                    const copy = {
                        ...n,
                        x: Math.round(24 + c * (NODE_WIDTH + 16)),
                        y: Math.round(railY + railPadTop + r * (STRUCTURED_NODE_HEIGHT + 12)),
                        width: NODE_WIDTH,
                        height: STRUCTURED_NODE_HEIGHT,
                        contracts: { dtos: [], enums: [], providers: [] },
                    };
                    displayNodes.push(copy);
                    displayById.set(copy.id, copy);
                    nodeToDisplayId.set(n.id, n.id);
                    displayLaneMap.set(copy.id, '__contracts__');
                    displayTypeMap.set(copy.id, n.type);
                });
                const rows = Math.ceil(auxNodes.length / cols);
                const railH = railPadTop + rows * (STRUCTURED_NODE_HEIGHT + 12) + 18;
                contractsRail = {
                    x: startX,
                    y: railY,
                    width: totalWidth,
                    height: railH,
                    title: 'Auxiliary Data Contracts (DTOs), Enums & DI Wiring (Providers)',
                    count: auxNodes.length,
                };
            }
        }

        // Build execution edges (exclude navigates/modal between screens in Layered view)
        const edgeBuckets = new Map();
        const layerSkipEdgeIds = new Set();

        (edges || []).forEach((e) => {
            const rawFrom = nodeById.get(e.from);
            const rawTo = nodeById.get(e.to);
            if (!rawFrom || !rawTo) return;
            if ((e.kind === 'navigates' || e.kind === 'modal') && rawFrom.type === 'screen' && rawTo.type === 'screen') {
                return;
            }
            const from = nodeToDisplayId.get(e.from);
            const to = nodeToDisplayId.get(e.to);
            if (!from || !to || from === to) return;
            if (from.startsWith('lane:') || to.startsWith('lane:')) return;
            if (!displayById.has(from) || !displayById.has(to)) return;

            const key = `${from}-->${to}`;
            if (!edgeBuckets.has(key)) edgeBuckets.set(key, []);
            edgeBuckets.get(key).push(e);
        });

        const displayEdges = [];
        const laneByKey = new Map(lanes.map((l) => [l.key, l]));
        const laneSkipIndex = new Map();
        let edgeIdx = 0;
        edgeBuckets.forEach((bucket, key) => {
            const first = bucket[0];
            const from = nodeToDisplayId.get(first.from);
            const to = nodeToDisplayId.get(first.to);
            const fromDisp = displayById.get(from);
            const toDisp = displayById.get(to);
            const fromLane = displayLaneMap.get(from);
            const toLane = displayLaneMap.get(to);
            const crossLane = Boolean(fromLane && toLane && fromLane !== toLane);
            const fromColIdx = LAYER_MAP.get(displayTypeMap.get(from))?.index ?? -1;
            const toColIdx = LAYER_MAP.get(displayTypeMap.get(to))?.index ?? -1;
            const sameColumn = Boolean(displayTypeMap.get(from) === displayTypeMap.get(to));
            const isSkip = bucket.some((ue) => isLayerSkipEdge(nodeById.get(ue.from), nodeById.get(ue.to), ue));
            let bypassY;
            let gutterOffset = 0;
            if (!crossLane && fromColIdx >= 0 && toColIdx - fromColIdx > 1) {
                const laneObj = laneByKey.get(fromLane);
                if (laneObj && Number.isFinite(laneObj.corridorTopY)) {
                    const k = laneSkipIndex.get(fromLane) || 0;
                    bypassY = laneObj.corridorTopY + (k % 4) * 18;
                    gutterOffset = (k % 3) * 8;
                    laneSkipIndex.set(fromLane, k + 1);
                }
            }
            const sharedSet = new Set();
            bucket.forEach((ue) => {
                (contracts.edgeSharedDtos.get(`${ue.from}-->${ue.to}`) || []).forEach((d) => sharedSet.add(d));
            });
            const sharedDtos = Array.from(sharedSet);
            const involvesVendor = isVendorNode(fromDisp) || isVendorNode(toDisp)
                || bucket.some((ue) => isVendorNode(nodeById.get(ue.from)) || isVendorNode(nodeById.get(ue.to)));

            const id = bucket.length === 1 ? first.id : `bundle:${key}`;
            if (isSkip) layerSkipEdgeIds.add(id);

            const baseLabel = bucket.length === 1 ? (first.label || first.kind || '') : summarizeBundleLabel(bucket);
            const edgeObj = {
                ...(bucket.length === 1 ? first : {}),
                id,
                from,
                to,
                kind: bucket.length === 1 ? first.kind : 'bundle',
                bundled: bucket.length > 1,
                count: bucket.length,
                label: baseLabel,
                default_label: bucket.length === 1 ? (first.default_label || first.label || '') : baseLabel,
                manual: bucket.some((ue) => ue.manual),
                underlyingEdges: bucket,
                involvesVendor,
                crossLane,
                sameColumn,
                isLayerSkip: isSkip,
                sharedDtos,
                bypassY,
                gutterOffset,
                channelOffset: ((edgeIdx % 7) - 3) * 11,
            };
            edgeIdx++;
            displayEdges.push(edgeObj);
        });

        const columns = execLayers.map((l) => ({
            ...l,
            y: 16,
            height: Math.max(200, cursorY - 24),
            count: layerCounts.get(l.key) || 0,
        }));

        return {
            displayNodes,
            displayEdges,
            groups,
            lanes,
            columns,
            contractsRail,
            nodeToDisplayId,
            contracts,
            layerSkipEdgeIds,
        };
    }

    function computeUserFlowLayout(nodes, edges, options = {}) {
        const screens = (nodes || []).filter((n) => n && n.type === 'screen');
        const screenById = new Map(screens.map((s) => [s.id, s]));
        const flowEdgesRaw = (edges || []).filter((e) => {
            if (!screenById.has(e.from) || !screenById.has(e.to)) return false;
            return e.kind === 'navigates' || e.kind === 'modal' || Boolean(e.manual);
        });

        const inDeg = new Map(screens.map((s) => [s.id, 0]));
        const adj = new Map(screens.map((s) => [s.id, []]));
        const connectedIds = new Set();

        flowEdgesRaw.forEach((e) => {
            if (e.from === e.to) return;
            connectedIds.add(e.from);
            connectedIds.add(e.to);
            adj.get(e.from).push(e.to);
            inDeg.set(e.to, (inDeg.get(e.to) || 0) + 1);
        });

        const connectedScreens = screens.filter((s) => connectedIds.has(s.id));
        const standaloneScreens = screens.filter((s) => !connectedIds.has(s.id));

        const priorityNames = new Set(['Home', 'Menu', 'SidebarMenu', 'Login', 'Register']);
        const depth = new Map();
        const zeroInRoots = connectedScreens.filter((s) => (inDeg.get(s.id) || 0) === 0);
        const seedCandidates = zeroInRoots.length > 0
            ? zeroInRoots
            : connectedScreens.filter((s) => priorityNames.has(s.label));
        const roots = (seedCandidates.length > 0 ? seedCandidates : connectedScreens.slice(0, 1))
            .slice()
            .sort((a, b) => {
                const pa = priorityNames.has(a.label) ? 0 : 1;
                const pb = priorityNames.has(b.label) ? 0 : 1;
                if (pa !== pb) return pa - pb;
                return String(a.label).localeCompare(String(b.label));
            });

        const queue = [];
        roots.forEach((r) => {
            if (!depth.has(r.id)) {
                depth.set(r.id, 0);
                queue.push(r.id);
            }
        });
        while (queue.length > 0) {
            const cur = queue.shift();
            const d = depth.get(cur) || 0;
            (adj.get(cur) || []).forEach((nxt) => {
                if (!depth.has(nxt)) {
                    depth.set(nxt, Math.min(d + 1, 5));
                    queue.push(nxt);
                }
            });
        }
        connectedScreens.forEach((s) => {
            if (!depth.has(s.id)) depth.set(s.id, 1);
        });

        const byDepth = new Map();
        connectedScreens.forEach((s) => {
            const col = depth.get(s.id) || 0;
            if (!byDepth.has(col)) byDepth.set(col, []);
            byDepth.get(col).push(s);
        });

        const displayNodes = [];
        const nodeToDisplayId = new Map();
        const colXStep = 340;
        const startX = 60;
        let maxConnectedY = 160;
        const depthKeys = Array.from(byDepth.keys()).sort((a, b) => a - b);

        const columns = depthKeys.map((colKey) => {
            const list = byDepth.get(colKey).sort((a, b) => String(a.label).localeCompare(String(b.label)));
            const colX = startX + colKey * colXStep;
            let y = 100;
            list.forEach((s) => {
                displayNodes.push({
                    ...s,
                    x: colX,
                    y,
                    width: NODE_WIDTH,
                    height: NODE_HEIGHT,
                    contracts: { dtos: [], providers: [] },
                });
                nodeToDisplayId.set(s.id, s.id);
                y += NODE_HEIGHT + 28;
            });
            if (y > maxConnectedY) maxConnectedY = y;
            return {
                key: `flow`,
                index: colKey,
                title: colKey === 0 ? 'Entry Screens' : `Step ${colKey}`,
                subtitle: colKey === 0 ? 'Roots & Navigation Shells' : 'Navigated / Modal targets',
                x: colX - 20,
                y: 16,
                width: NODE_WIDTH + 40,
                height: Math.max(180, y - 10),
                count: list.length,
            };
        });

        const lanes = [];
        if (standaloneScreens.length > 0) {
            const bandY = maxConnectedY + 46;
            const cols = Math.max(4, Math.min(6, Math.ceil(Math.sqrt(standaloneScreens.length))));
            const sorted = standaloneScreens.slice().sort((a, b) => String(a.label).localeCompare(String(b.label)));
            sorted.forEach((s, idx) => {
                const r = Math.floor(idx / cols);
                const c = idx % cols;
                displayNodes.push({
                    ...s,
                    x: startX + 180 + c * (NODE_WIDTH + 20),
                    y: bandY + 18 + r * (NODE_HEIGHT + 16),
                    width: NODE_WIDTH,
                    height: NODE_HEIGHT,
                    contracts: { dtos: [], providers: [] },
                });
                nodeToDisplayId.set(s.id, s.id);
            });
            const rows = Math.ceil(sorted.length / cols);
            const bandH = 18 + rows * (NODE_HEIGHT + 16) + 18;
            lanes.push({
                key: 'Standalone Screens',
                label: 'Standalone Screens',
                index: 0,
                x: startX,
                y: bandY,
                width: 180 + cols * (NODE_WIDTH + 20) + 20,
                height: bandH,
                headerWidth: LANE_HEADER_WIDTH,
                collapsed: false,
                nodeCount: sorted.length,
                isShared: false,
                vendorOnly: false,
                countsByLayer: {},
                memberIds: sorted.map((s) => s.id),
            });
        }

        const displayEdges = flowEdgesRaw
            .filter((e) => e.from !== e.to)
            .map((e, idx) => ({
                ...e,
                bundled: false,
                count: 1,
                underlyingEdges: [e],
                involvesVendor: isVendorNode(screenById.get(e.from)) || isVendorNode(screenById.get(e.to)),
                isModalEdge: e.kind === 'modal',
                channelOffset: ((idx % 5) - 2) * 10,
            }));

        return {
            displayNodes,
            displayEdges,
            groups: [],
            lanes,
            columns,
            contractsRail: null,
            nodeToDisplayId,
            layerSkipEdgeIds: new Set(),
        };
    }

    function computeVerticalSliceLayout(allNodes, allEdges, target, options = {}) {
        const opts = options || {};
        const showTesting = Boolean(opts.showTesting);
        const vendorMode = opts.vendorMode || 'all';
        const rawAllNodes = allNodes || [];
        const rawAllEdges = allEdges || [];
        const nodes = rawAllNodes.filter((n) => !isNodeHiddenByVendorMode(n, rawAllNodes, rawAllEdges, vendorMode, showTesting));
        const byId = new Map(nodes.map((n) => [n.id, n]));
        const edges = rawAllEdges.filter((e) => byId.has(e.from) && byId.has(e.to));
        const contracts = computeContractsMetadata(rawAllNodes, rawAllEdges, { vendorMode, showTesting });

        const execLayerSet = new Set(LAYER_DEFINITIONS.map((l) => l.key));
        const seedIds = new Set();

        if (target && target.kind === 'node' && byId.has(target.id)) {
            seedIds.add(target.id);
        } else if (target && target.kind === 'domain' && target.domain) {
            nodes.forEach((n) => {
                if (!execLayerSet.has(n.type)) return;
                if (resolveNodeDomain(n, rawAllNodes, rawAllEdges, { vendorMode, showTesting }) === target.domain) {
                    seedIds.add(n.id);
                }
            });
        }

        // Bidirectional BFS over execution edges (skip DTO/Provider/navigates noise during slice crawl)
        const execIds = new Set();
        const sliceEdgesRaw = [];
        const visited = new Set();
        const queue = Array.from(seedIds);
        queue.forEach((id) => {
            visited.add(id);
            const n = byId.get(id);
            if (n && execLayerSet.has(n.type)) execIds.add(id);
        });

        while (queue.length > 0) {
            const cur = queue.shift();
            edges.forEach((e) => {
                if (e.from !== cur && e.to !== cur) return;
                const otherId = e.from === cur ? e.to : e.from;
                const other = byId.get(otherId);
                if (!other) return;
                if (isAuxiliaryType(other.type)) return;
                if ((e.kind === 'navigates' || e.kind === 'modal') && byId.get(e.from)?.type === 'screen' && byId.get(e.to)?.type === 'screen') {
                    return;
                }
                sliceEdgesRaw.push(e);
                if (!visited.has(otherId)) {
                    visited.add(otherId);
                    execIds.add(otherId);
                    queue.push(otherId);
                }
            });
        }

        // Collect unique slice execution edges
        const seenEdgeIds = new Set();
        const uniqueSliceEdges = [];
        sliceEdgesRaw.forEach((e) => {
            if (!seenEdgeIds.has(e.id) && execIds.has(e.from) && execIds.has(e.to)) {
                seenEdgeIds.add(e.id);
                uniqueSliceEdges.push(e);
            }
        });

        // Attach DTOs, Enums, and Providers connected to any execution node (and Enums used by attached DTOs)
        const auxIdSet = new Set();
        const auxEdges = [];
        execIds.forEach((eid) => {
            edges.forEach((e) => {
                if (e.from !== eid && e.to !== eid) return;
                const otherId = e.from === eid ? e.to : e.from;
                const other = byId.get(otherId);
                if (!other) return;
                if (isAuxiliaryType(other.type)) {
                    if (vendorMode === 'hidden' && other.type === 'provider') {
                        const targetExec = byId.get(eid);
                        if (!targetExec || targetExec.type === 'datastore') return;
                    }
                    auxIdSet.add(otherId);
                    if (!seenEdgeIds.has(e.id)) {
                        seenEdgeIds.add(e.id);
                        auxEdges.push(e);
                    }
                }
            });
        });
        Array.from(auxIdSet).forEach((aid) => {
            const auxNode = byId.get(aid);
            if (!auxNode || auxNode.type !== 'dto') return;
            edges.forEach((e) => {
                if (e.from !== aid && e.to !== aid) return;
                const otherId = e.from === aid ? e.to : e.from;
                const other = byId.get(otherId);
                if (!other || other.type !== 'enum') return;
                auxIdSet.add(otherId);
                if (!seenEdgeIds.has(e.id)) {
                    seenEdgeIds.add(e.id);
                    auxEdges.push(e);
                }
            });
        });

        // Collect layer display metadata for DTO footers and Provider binding filters
        const LAYER_SHORT_NAMES = {
            screen: 'Screen',
            request: 'Request',
            service: 'Service',
            repository: 'Repository',
            datastore: 'Data Store',
        };
        const visibleExecFqcns = new Set();
        const visibleExecShorts = new Set();
        const visibleExecIfaces = new Set();
        execIds.forEach((eid) => {
            const n = byId.get(eid);
            if (!n) return;
            if (n.meta?.fqcn) visibleExecFqcns.add(String(n.meta.fqcn));
            if (n.label) visibleExecShorts.add(String(n.label));
            (n.meta?.implements || []).forEach((iface) => visibleExecIfaces.add(String(iface)));
        });

        const getSliceBindingsForProvider = (prov) => {
            const rawBindings = Array.isArray(prov.meta?.bindings) ? prov.meta.bindings : [];
            const linkedExecIds = new Set();
            auxEdges.forEach((e) => {
                if (e.from === prov.id && execIds.has(e.to)) linkedExecIds.add(e.to);
                if (e.to === prov.id && execIds.has(e.from)) linkedExecIds.add(e.from);
            });
            const relevant = [];
            rawBindings.forEach((b) => {
                const abs = String(b.abstract || '');
                const con = String(b.concrete || '');
                const absShort = abs.split('\\').pop() || abs;
                const conShort = con.split('\\').pop() || con;
                const matchesVisible = visibleExecFqcns.has(con)
                    || visibleExecShorts.has(conShort)
                    || visibleExecIfaces.has(abs)
                    || (linkedExecIds.size > 0 && Array.from(linkedExecIds).some((eid) => {
                        const en = byId.get(eid);
                        return en && (en.label === conShort || en.meta?.fqcn === con);
                    }));
                if (matchesVisible) {
                    relevant.push({ abstractShort: absShort, concreteShort: conShort, label: `${absShort} → ${conShort}` });
                }
            });
            return relevant;
        };

        // Position execution nodes in the 5 strict columns, vertically centered
        const byLayer = new Map(LAYER_DEFINITIONS.map((l) => [l.key, []]));
        execIds.forEach((id) => {
            const n = byId.get(id);
            if (n && byLayer.has(n.type)) {
                byLayer.get(n.type).push(n);
            }
        });

        let maxColHeight = STRUCTURED_NODE_HEIGHT;
        byLayer.forEach((list) => {
            list.sort((a, b) => String(a.label).localeCompare(String(b.label)));
            const h = list.length * STRUCTURED_NODE_HEIGHT + Math.max(0, list.length - 1) * 18;
            if (h > maxColHeight) maxColHeight = h;
        });

        // Reserve upper corridor for forward execution edges that skip intermediate columns
        const skipColEdges = uniqueSliceEdges.filter((e) => {
            const fi = LAYER_MAP.get(byId.get(e.from)?.type)?.index ?? -1;
            const ti = LAYER_MAP.get(byId.get(e.to)?.type)?.index ?? -1;
            return fi >= 0 && ti - fi > 1;
        });
        const skipCorridorHeight = skipColEdges.length > 0 ? 28 + skipColEdges.length * 24 : 0;
        const skipRouteMap = new Map();
        skipColEdges.forEach((e, k) => {
            skipRouteMap.set(e.id, {
                bypassY: 98 + k * 24,
                gutterOffset: (k % 3) * 8,
            });
        });

        const topY = 104 + skipCorridorHeight;
        const displayNodes = [];
        const displayById = new Map();
        const nodeToDisplayId = new Map();

        const columns = LAYER_DEFINITIONS.map((layer) => {
            const list = byLayer.get(layer.key) || [];
            const colH = list.length * STRUCTURED_NODE_HEIGHT + Math.max(0, list.length - 1) * 18;
            let y = topY + Math.max(0, (maxColHeight - colH) / 2);
            const colX = layer.x - 120 + (layer.width - NODE_WIDTH) / 2;
            list.forEach((n) => {
                const copy = {
                    ...n,
                    x: Math.round(colX),
                    y: Math.round(y),
                    width: NODE_WIDTH,
                    height: STRUCTURED_NODE_HEIGHT,
                    contracts: contracts.nodeContracts.get(n.id) || { dtos: [], providers: [] },
                };
                displayNodes.push(copy);
                displayById.set(copy.id, copy);
                nodeToDisplayId.set(n.id, n.id);
                y += STRUCTURED_NODE_HEIGHT + 18;
            });
            return {
                ...layer,
                x: layer.x - 120,
                y: 26,
                height: topY - 26 + maxColHeight + 24,
                count: list.length,
            };
        });

        // Separate Bottom Panels: DTOs, Enums & Providers
        const dtoNodes = Array.from(auxIdSet)
            .map((id) => byId.get(id))
            .filter((n) => n && n.type === 'dto')
            .sort((a, b) => String(a.label).localeCompare(String(b.label)));
        const enumNodes = Array.from(auxIdSet)
            .map((id) => byId.get(id))
            .filter((n) => n && n.type === 'enum')
            .sort((a, b) => String(a.label).localeCompare(String(b.label)));
        const providerNodes = Array.from(auxIdSet)
            .map((id) => byId.get(id))
            .filter((n) => n && n.type === 'provider')
            .sort((a, b) => String(a.label).localeCompare(String(b.label)));

        const auxNodes = [...dtoNodes, ...enumNodes, ...providerNodes];
        const totalWidth = columns[columns.length - 1].x + columns[columns.length - 1].width - columns[0].x;
        const railX = columns[0].x;
        const auxChannelGap = auxEdges.length > 0 ? Math.min(92, 48 + Math.min(auxEdges.length, 6) * 8) : 36;
        const panelY = topY + maxColHeight + auxChannelGap;
        const panelPadTop = 58;
        const panelPadBottom = 18;
        const panelPadX = 16;
        const cardGap = 14;
        const SLICE_DTO_WIDTH = 270;
        const SLICE_ENUM_WIDTH = 260;
        const SLICE_PROV_WIDTH = 290;

        const contractsPanels = [];
        const placePanelCards = (list, extras, panelX, panelWidth, cardW, cardH) => {
            const innerW = Math.max(cardW, panelWidth - panelPadX * 2);
            const cols = Math.max(1, Math.floor((innerW + cardGap) / (cardW + cardGap)));
            const actualW = Math.min(cardW, Math.max(210, Math.floor((innerW - (cols - 1) * cardGap) / cols)));
            list.forEach((n, idx) => {
                const r = Math.floor(idx / cols);
                const c = idx % cols;
                const copy = {
                    ...n,
                    x: Math.round(panelX + panelPadX + c * (actualW + cardGap)),
                    y: Math.round(panelY + panelPadTop + r * (cardH + cardGap)),
                    width: actualW,
                    height: cardH,
                    isSliceAuxCard: true,
                    contracts: { dtos: [], enums: [], providers: [] },
                    ...extras[idx],
                };
                displayNodes.push(copy);
                displayById.set(copy.id, copy);
                nodeToDisplayId.set(n.id, n.id);
            });
            const rows = Math.ceil(list.length / cols);
            return panelPadTop + rows * cardH + Math.max(0, rows - 1) * cardGap + panelPadBottom;
        };

        const buildDtoExtra = (dto) => {
            const fields = (dto.meta?.properties || []).map((p) => (p.type ? `${p.type} $${p.name}` : `$${p.name}`));
            const userIds = [];
            const userLayerSet = new Set();
            auxEdges.forEach((e) => {
                if (e.from === dto.id && execIds.has(e.to)) {
                    userIds.push(e.to);
                    const t = byId.get(e.to)?.type;
                    if (t) userLayerSet.add(t);
                } else if (e.to === dto.id && execIds.has(e.from)) {
                    userIds.push(e.from);
                    const t = byId.get(e.from)?.type;
                    if (t) userLayerSet.add(t);
                }
            });
            const sliceUsers = LAYER_DEFINITIONS
                .filter((l) => userLayerSet.has(l.key))
                .map((l) => LAYER_SHORT_NAMES[l.key] || l.key);
            return {
                sliceFields: fields,
                sliceUsers,
                sliceUserNodeIds: Array.from(new Set(userIds)),
            };
        };

        const buildEnumExtra = (en) => {
            const cases = (en.meta?.cases || []).map((c) => (
                c.value !== null && c.value !== undefined
                    ? `${c.name} = ${typeof c.value === 'string' ? `'${c.value}'` : c.value}`
                    : c.name
            ));
            const userIds = [];
            const userLabels = new Set();
            auxEdges.forEach((e) => {
                const otherId = e.from === en.id ? e.to : (e.to === en.id ? e.from : null);
                if (!otherId) return;
                const other = byId.get(otherId);
                if (!other) return;
                userIds.push(otherId);
                userLabels.add(LAYER_SHORT_NAMES[other.type] || (other.type === 'dto' ? 'DTO' : other.type));
            });
            return {
                sliceCases: cases,
                sliceUsers: Array.from(userLabels),
                sliceUserNodeIds: Array.from(new Set(userIds)),
            };
        };

        const buildProvExtra = (prov) => ({
            sliceBindings: getSliceBindingsForProvider(prov),
        });

        const dtoExtras = dtoNodes.map((n) => buildDtoExtra(n));
        const enumExtras = enumNodes.map((n) => buildEnumExtra(n));
        const provExtras = providerNodes.map((n) => buildProvExtra(n));
        const dtoCardH = dtoExtras.reduce(
            (max, ex) => Math.max(max, computeSliceAuxCardHeight(ex.sliceFields.length, ex.sliceUsers.length > 0)),
            128,
        );
        const enumCardH = enumExtras.reduce(
            (max, ex) => Math.max(max, computeSliceAuxCardHeight(ex.sliceCases.length, ex.sliceUsers.length > 0)),
            128,
        );
        const provCardH = provExtras.reduce(
            (max, ex) => Math.max(max, computeSliceAuxCardHeight(ex.sliceBindings.length, false)),
            128,
        );

        const activePanelSpecs = [];
        if (dtoNodes.length > 0) {
            activePanelSpecs.push({
                kind: 'dto',
                title: '📦 Data Contracts (DTOs)',
                subtitle: 'Shared data structures passed across layers',
                nodes: dtoNodes,
                extras: dtoExtras,
                cardW: SLICE_DTO_WIDTH,
                cardH: dtoCardH,
            });
        }
        if (enumNodes.length > 0) {
            activePanelSpecs.push({
                kind: 'enum',
                title: '🏷 Domain Enums',
                subtitle: 'Selection-ready BackedEnums used in this slice',
                nodes: enumNodes,
                extras: enumExtras,
                cardW: SLICE_ENUM_WIDTH,
                cardH: enumCardH,
            });
        }
        if (providerNodes.length > 0) {
            activePanelSpecs.push({
                kind: 'provider',
                title: '🔌 Dependency Wiring (Providers)',
                subtitle: 'Interface-to-implementation bindings for this slice',
                nodes: providerNodes,
                extras: provExtras,
                cardW: SLICE_PROV_WIDTH,
                cardH: provCardH,
            });
        }

        if (activePanelSpecs.length > 0) {
            const panelGap = 20;
            const nPanels = activePanelSpecs.length;
            const baseW = Math.floor((totalWidth - panelGap * (nPanels - 1)) / nPanels);
            let maxPanelH = 0;
            const placed = activePanelSpecs.map((spec, idx) => {
                const px = railX + idx * (baseW + panelGap);
                const pw = idx === nPanels - 1 ? (totalWidth - idx * (baseW + panelGap)) : baseW;
                const h = placePanelCards(spec.nodes, spec.extras, px, pw, spec.cardW, spec.cardH);
                maxPanelH = Math.max(maxPanelH, h);
                return { spec, px, pw };
            });
            placed.forEach(({ spec, px, pw }) => {
                contractsPanels.push({
                    kind: spec.kind,
                    title: spec.title,
                    subtitle: spec.subtitle,
                    count: spec.nodes.length,
                    x: px,
                    y: panelY,
                    width: pw,
                    height: maxPanelH,
                });
            });
        }

        // Union bounding box kept for backward compatibility and fitToView()
        let contractsRail = null;
        if (contractsPanels.length > 0) {
            const maxH = Math.max(...contractsPanels.map((p) => p.height));
            contractsRail = {
                x: railX,
                y: panelY,
                width: totalWidth,
                height: maxH,
                title: 'Slice Data Contracts (DTOs), Enums & DI Wiring (Providers)',
                count: auxNodes.length,
            };
        }

        const layerSkipEdgeIds = new Set();
        let auxLaneIdx = 0;
        const displayEdges = [...uniqueSliceEdges, ...auxEdges].map((e, idx) => {
            const fromNode = displayById.get(e.from);
            const toNode = displayById.get(e.to);
            const isSkip = isLayerSkipEdge(fromNode, toNode, e);
            if (isSkip) layerSkipEdgeIds.add(e.id);
            const isDtoEdge = fromNode?.type === 'dto' || toNode?.type === 'dto';
            const isEnumEdge = fromNode?.type === 'enum' || toNode?.type === 'enum';
            const isProviderEdge = fromNode?.type === 'provider' || toNode?.type === 'provider';
            const isAux = isDtoEdge || isEnumEdge || isProviderEdge;
            const skipRoute = skipRouteMap.get(e.id);
            const auxLaneY = isAux ? (topY + maxColHeight + 16 + ((auxLaneIdx++) % 6) * 10) : undefined;
            const sharedDtos = contracts.edgeSharedDtos.get(`${e.from}-->${e.to}`) || [];
            return {
                ...e,
                bundled: false,
                count: 1,
                underlyingEdges: [e],
                involvesVendor: isVendorNode(fromNode) || isVendorNode(toNode),
                isLayerSkip: isSkip,
                isAuxiliaryEdge: isAux,
                isDtoEdge,
                isEnumEdge,
                isProviderEdge,
                bypassY: skipRoute?.bypassY,
                gutterOffset: skipRoute?.gutterOffset || 0,
                auxLaneY,
                sharedDtos,
                channelOffset: ((idx % 5) - 2) * 10,
            };
        });

        return {
            displayNodes,
            displayEdges,
            groups: [],
            lanes: [],
            columns,
            contractsRail,
            contractsPanels,
            nodeToDisplayId,
            contracts,
            layerSkipEdgeIds,
            sliceStats: {
                executionNodes: execIds.size,
                dtos: dtoNodes.length,
                enums: enumNodes.length,
                providers: providerNodes.length,
                edges: uniqueSliceEdges.length,
            },
        };
    }

    function applyAutoLayout(nodes, options = {}) {
        const input = nodes || [];
        if (!options || !options.groupByFolder) {
            const rowCounts = {};
            return input.map((n) => {
                const col = n.type === 'dto' ? 'dto' : n.type;
                const x = LEGACY_COLUMN_X[col] !== undefined ? LEGACY_COLUMN_X[col] : 740;
                const idx = rowCounts[col] || 0;
                rowCounts[col] = idx + 1;
                return {
                    ...n,
                    x,
                    y: 80 + idx * 130,
                };
            });
        }

        const groupState = options.groupState || {};
        const autoCollapseMin = Number.isFinite(options.autoCollapseMin) ? Number(options.autoCollapseMin) : 2;
        const onGroupPositions = typeof options.onGroupPositions === 'function' ? options.onGroupPositions : null;
        const colBuckets = {};

        input.forEach((n) => {
            const col = n.type === 'dto' ? 'dto' : n.type;
            if (!colBuckets[col]) colBuckets[col] = { ungrouped: [], groups: new Map() };
            if (n.folder && n.group_id) {
                if (!colBuckets[col].groups.has(n.group_id)) {
                    colBuckets[col].groups.set(n.group_id, []);
                }
                colBuckets[col].groups.get(n.group_id).push(n);
            } else {
                colBuckets[col].ungrouped.push(n);
            }
        });

        const posById = new Map();
        const groupPositions = {};

        Object.keys(colBuckets).forEach((col) => {
            const baseX = COLUMN_X[col] !== undefined ? COLUMN_X[col] : 810;
            let cursorY = 80;

            const bucket = colBuckets[col];
            bucket.ungrouped.forEach((n) => {
                posById.set(n.id, { x: baseX, y: cursorY });
                cursorY += 108;
            });

            bucket.groups.forEach((members, groupId) => {
                const explicit = groupState[groupId];
                const collapsed = typeof explicit?.collapsed === 'boolean'
                    ? explicit.collapsed
                    : members.length >= autoCollapseMin;

                if (collapsed) {
                    groupPositions[groupId] = { x: baseX, y: cursorY };
                    members.forEach((m, idx) => {
                        posById.set(m.id, { x: baseX, y: cursorY + idx * 2 });
                    });
                    cursorY += 126;
                } else {
                    const useTwoCols = members.length >= 4;
                    const cols = useTwoCols ? 2 : 1;
                    const topPad = 42;
                    members.forEach((m, idx) => {
                        const r = Math.floor(idx / cols);
                        const c = idx % cols;
                        posById.set(m.id, {
                            x: baseX + 20 + c * (NODE_WIDTH + 20),
                            y: cursorY + topPad + r * (NODE_HEIGHT + 22),
                        });
                    });
                    const rows = Math.ceil(members.length / cols);
                    groupPositions[groupId] = { x: baseX, y: cursorY };
                    cursorY += topPad + rows * (NODE_HEIGHT + 22) + 42;
                }
            });
        });

        if (onGroupPositions) {
            onGroupPositions(groupPositions);
        }

        return input.map((n) => {
            const pos = posById.get(n.id);
            return pos ? { ...n, x: pos.x, y: pos.y } : { ...n };
        });
    }

    function umlVisibilitySymbol(vis) {
        if (vis === 'private') return '-';
        if (vis === 'protected') return '#';
        return '+';
    }

    function formatUmlAttributes(node) {
        if (node.type === 'enum') {
            const cases = Array.isArray(node.meta?.cases) ? node.meta.cases : [];
            return cases.map((c) => {
                const val = c.value !== null && c.value !== undefined ? ` = ${typeof c.value === 'string' ? `'${c.value}'` : c.value}` : '';
                return `+ ${c.name}${val}`;
            });
        }
        const props = Array.isArray(node.meta?.properties) ? node.meta.properties : [];
        if (node.type === 'model') {
            const fillable = Array.isArray(node.meta?.fillable) ? node.meta.fillable : [];
            const casts = node.meta?.casts && typeof node.meta.casts === 'object' ? node.meta.casts : {};
            const lines = [];
            if (fillable.length > 0) {
                fillable.forEach((col) => {
                    const c = casts[col] ? `: ${casts[col]}` : '';
                    lines.push(`+ ${col}${c}`);
                });
            } else {
                props.forEach((p) => {
                    const sym = umlVisibilitySymbol(p.visibility);
                    lines.push(`${sym} $${p.name}${p.type ? `: ${p.type}` : ''}`);
                });
            }
            return lines;
        }
        return props.map((p) => {
            const sym = umlVisibilitySymbol(p.visibility);
            return `${sym} $${p.name}${p.type ? `: ${p.type}` : ''}`;
        });
    }

    function formatUmlMethods(node) {
        const methods = Array.isArray(node.meta?.methods) ? node.meta.methods : [];
        return methods.map((m) => {
            const sym = umlVisibilitySymbol(m.visibility);
            const params = m.params ? String(m.params) : '';
            const ret = m.return_type ? `: ${m.return_type}` : '';
            return `${sym} ${m.name}(${params})${ret}`;
        });
    }

    function computeClassDiagramLayout(nodes, edges, models = [], options = {}) {
        const search = String(options?.search || '').trim().toLowerCase();
        const showTesting = Boolean(options?.showTesting);
        const vendorMode = options?.vendorMode || 'hidden';

        const CLASS_TYPE_ORDER = {
            screen: 0,
            request: 1,
            dto: 2,
            enum: 3,
            service: 4,
            repository: 5,
            model: 6,
            provider: 7,
        };

        const STEREOTYPE_MAP = {
            screen: '«screen»',
            request: '«request»',
            dto: '«dto»',
            enum: '«enum»',
            service: '«service»',
            repository: '«repository»',
            model: '«model»',
            provider: '«provider»',
        };

        const classNodes = [];
        const nodeIdByFqcn = new Map();
        const seenIds = new Set();

        (nodes || []).forEach((n) => {
            if (!n || n.type === 'datastore') return;
            if (isNodeHiddenByVendorMode(n, nodes, edges, vendorMode, showTesting)) return;
            if (!showTesting && n.is_testing) return;
            if (seenIds.has(n.id)) return;
            seenIds.add(n.id);
            const cloned = { ...n };
            classNodes.push(cloned);
            if (n.meta?.fqcn) nodeIdByFqcn.set(String(n.meta.fqcn).replace(/^\\+/, ''), n.id);
        });

        // Include Eloquent Models as first-class UML classes
        (models || []).forEach((m) => {
            if (!m || !m.fqcn) return;
            const id = `model:${m.fqcn}`;
            if (seenIds.has(id)) return;
            seenIds.add(id);
            const modelNode = {
                id,
                type: 'model',
                label: m.name || m.fqcn.split('\\').pop(),
                subtitle: m.table ? `table: ${m.table}` : '',
                file: m.file || '',
                relative_file: m.relative_file || `app/Models/${m.ref}.php`,
                line: m.line || 1,
                origin: 'app',
                folder: m.folder || '',
                is_testing: false,
                meta: {
                    fqcn: m.fqcn,
                    origin: 'app',
                    table: m.table,
                    extends: m.extends || 'Illuminate\\Database\\Eloquent\\Model',
                    implements: Array.isArray(m.implements) ? m.implements : [],
                    fillable: Array.isArray(m.fillable) ? m.fillable : [],
                    casts: m.casts && typeof m.casts === 'object' ? m.casts : {},
                    properties: Array.isArray(m.properties) ? m.properties : [],
                    methods: Array.isArray(m.methods) ? m.methods : [],
                    relations: Array.isArray(m.relations) ? m.relations : [],
                },
            };
            classNodes.push(modelNode);
            nodeIdByFqcn.set(String(m.fqcn).replace(/^\\+/, ''), id);
        });

        // Search filter
        const visibleNodes = search
            ? classNodes.filter((n) => {
                const hay = [
                    n.label,
                    n.type,
                    n.folder,
                    n.subtitle,
                    n.meta?.fqcn,
                    ...(Array.isArray(n.meta?.properties) ? n.meta.properties.map((p) => p.name) : []),
                    ...(Array.isArray(n.meta?.methods) ? n.meta.methods.map((m) => m.name) : []),
                ].join(' ').toLowerCase();
                return hay.includes(search);
            })
            : classNodes;

        const visibleIds = new Set(visibleNodes.map((n) => n.id));

        // Build UML class edges (architecture edges + Eloquent model relations + repo->model associations)
        const umlEdgesById = new Map();
        const addUmlEdge = (from, to, kind, label, extra = {}) => {
            if (!from || !to || from === to || !visibleIds.has(from) || !visibleIds.has(to)) return;
            const id = `uml:${from}-->${to}:${kind}:${label}`;
            if (umlEdgesById.has(id)) return;
            const isExtends = kind === 'extends';
            const isImplements = kind === 'implements';
            const isDependency = ['uses_dto', 'uses_enum', 'uses_request', 'validates', 'dependency'].includes(kind);
            umlEdgesById.set(id, {
                id,
                from,
                to,
                kind,
                label,
                isUmlEdge: true,
                isUmlExtends: isExtends,
                isUmlImplements: isImplements,
                isUmlDependency: isDependency,
                ...extra,
            });
        };

        (edges || []).forEach((e) => {
            if (!visibleIds.has(e.from) || !visibleIds.has(e.to)) return;
            if (e.kind === 'navigates' || e.kind === 'modal') return;
            addUmlEdge(e.from, e.to, e.kind || 'association', e.label || e.kind || 'uses');
        });

        // Model <-> Model UML relations
        visibleNodes.forEach((n) => {
            if (n.type !== 'model') return;
            const rels = Array.isArray(n.meta?.relations) ? n.meta.relations : [];
            rels.forEach((rel) => {
                const targetFqcn = String(rel.target_fqcn || '').replace(/^\\+/, '');
                const targetId = nodeIdByFqcn.get(targetFqcn);
                if (!targetId) return;
                const mult = rel.kind === 'belongs_to'
                    ? 'N..1'
                    : rel.kind === 'belongs_to_many'
                        ? 'N..M'
                        : rel.kind === 'has_one'
                            ? '1..1'
                            : '1..N';
                addUmlEdge(n.id, targetId, 'association', `${rel.method} (${mult})`);
            });

            // Link Repositories that reference this model name
            const modelShort = n.label;
            visibleNodes.forEach((other) => {
                if (other.type === 'repository' && other.label.toLowerCase().includes(modelShort.toLowerCase())) {
                    addUmlEdge(other.id, n.id, 'association', 'maps');
                }
            });
        });

        // Group into domain lanes & arrange in non-overlapping grid per lane
        const CARD_W = 264;
        const COL_GAP = 56;
        const ROW_GAP = 36;
        const LANE_HEADER_W = 176;
        const LANE_PAD_X = 24;
        const LANE_PAD_Y = 20;
        const LANE_GAP = 28;
        const MAX_COLS = 4;

        const domainMap = new Map();
        visibleNodes.forEach((n) => {
            const topDomain = n.folder ? String(n.folder).split('/')[0] : 'Core';
            if (!domainMap.has(topDomain)) domainMap.set(topDomain, []);
            domainMap.get(topDomain).push(n);
        });

        const sortedDomains = Array.from(domainMap.keys()).sort((a, b) => {
            if (a === 'Core') return -1;
            if (b === 'Core') return 1;
            return a.localeCompare(b);
        });

        const displayNodes = [];
        const lanes = [];
        let cursorY = 40;
        let maxWorldX = LANE_HEADER_W + LANE_PAD_X * 2 + CARD_W;

        sortedDomains.forEach((domain, laneIdx) => {
            const members = domainMap.get(domain).sort((a, b) => {
                const oa = CLASS_TYPE_ORDER[a.type] ?? 99;
                const ob = CLASS_TYPE_ORDER[b.type] ?? 99;
                if (oa !== ob) return oa - ob;
                return String(a.label).localeCompare(String(b.label));
            });

            const colsInLane = Math.min(MAX_COLS, Math.max(1, members.length));
            const rowsCount = Math.ceil(members.length / colsInLane);
            const rowHeights = [];
            const prepared = members.map((n) => {
                const attrs = formatUmlAttributes(n);
                const methods = formatUmlMethods(n);
                const visibleAttrs = Math.min(6, attrs.length) + (attrs.length > 6 ? 1 : 0);
                const visibleMethods = Math.min(6, methods.length) + (methods.length > 6 ? 1 : 0);
                const headerH = 54 + (n.meta?.extends ? 14 : 0);
                const attrsH = Math.max(26, 12 + visibleAttrs * 17);
                const methodsH = Math.max(26, 12 + visibleMethods * 17);
                const height = Math.max(118, headerH + attrsH + methodsH + 10);
                return {
                    ...n,
                    isUmlClassCard: true,
                    umlStereotype: STEREOTYPE_MAP[n.type] || `«${n.type}»`,
                    umlExtends: n.meta?.extends ? String(n.meta.extends).split('\\').pop() : null,
                    umlAttrs: attrs,
                    umlMethods: methods,
                    width: CARD_W,
                    height,
                };
            });

            for (let r = 0; r < rowsCount; r++) {
                let maxH = 120;
                for (let c = 0; c < colsInLane; c++) {
                    const item = prepared[r * colsInLane + c];
                    if (item && item.height > maxH) maxH = item.height;
                }
                rowHeights.push(maxH);
            }

            let yOffset = cursorY + LANE_PAD_Y;
            for (let r = 0; r < rowsCount; r++) {
                for (let c = 0; c < colsInLane; c++) {
                    const item = prepared[r * colsInLane + c];
                    if (!item) continue;
                    const x = LANE_HEADER_W + LANE_PAD_X + c * (CARD_W + COL_GAP);
                    item.x = x;
                    item.y = yOffset;
                    maxWorldX = Math.max(maxWorldX, x + CARD_W + LANE_PAD_X);
                    displayNodes.push(item);
                }
                yOffset += rowHeights[r] + ROW_GAP;
            }

            const laneHeight = Math.max(150, (yOffset - ROW_GAP + LANE_PAD_Y) - cursorY);
            lanes.push({
                key: domain,
                label: domain,
                index: laneIdx,
                x: 20,
                y: cursorY,
                width: 0,
                height: laneHeight,
                nodeCount: members.length,
                vendorOnly: members.every((m) => isVendorNode(m)),
                isShared: false,
                collapsed: false,
            });
            cursorY += laneHeight + LANE_GAP;
        });

        const totalWidth = Math.max(720, maxWorldX - 20);
        lanes.forEach((l) => {
            l.width = totalWidth;
        });

        return {
            displayNodes,
            displayEdges: Array.from(umlEdgesById.values()),
            groups: [],
            lanes,
            columns: [],
            contractsRail: null,
            contractsPanels: [],
            contracts: null,
            layerSkipEdgeIds: new Set(),
        };
    }

    function computeDataModelLayout(dataModel, options = {}) {
        const rawTables = Array.isArray(dataModel?.tables) ? dataModel.tables : [];
        const rawRelations = Array.isArray(dataModel?.relations) ? dataModel.relations : [];
        const search = String(options?.search || '').trim().toLowerCase();
        const showSystemTables = Boolean(options?.showSystemTables);
        const vendorMode = options?.vendorMode || 'hidden';

        let tables = rawTables.filter((t) => {
            if (!t) return false;
            if (t.is_system && !showSystemTables) return false;
            if (vendorMode === 'hidden' && t.origin === 'vendor') return false;
            return true;
        });

        if (search) {
            tables = tables.filter((t) => {
                const hay = [
                    t.table,
                    t.model_name,
                    t.folder,
                    ...(Array.isArray(t.columns) ? t.columns.map((c) => `${c.name} ${c.type}`) : []),
                ].join(' ').toLowerCase();
                return hay.includes(search);
            });
        }

        const visibleIds = new Set(tables.map((t) => t.id));
        const visibleRelations = rawRelations
            .filter((r) => r && visibleIds.has(r.from) && visibleIds.has(r.to))
            .map((r) => ({
                ...r,
                isErdEdge: true,
                isErdManyToMany: r.kind === 'many_to_many',
                label: `${r.cardinality_from || 'N'}:${r.cardinality_to || '1'} · ${r.label || ''}`.trim(),
            }));

        // Rank parent tables (higher in-degree) earlier inside each domain lane
        const inDegree = new Map();
        visibleRelations.forEach((r) => {
            inDegree.set(r.to, (inDegree.get(r.to) || 0) + 1);
        });

        const CARD_W = 276;
        const COL_GAP = 68;
        const ROW_GAP = 40;
        const LANE_HEADER_W = 176;
        const LANE_PAD_X = 24;
        const LANE_PAD_Y = 20;
        const LANE_GAP = 28;
        const MAX_COLS = 4;

        const domainMap = new Map();
        tables.forEach((t) => {
            const laneKey = t.is_system
                ? 'System Tables'
                : (t.folder ? String(t.folder).split('/')[0] : 'Core');
            if (!domainMap.has(laneKey)) domainMap.set(laneKey, []);
            domainMap.get(laneKey).push(t);
        });

        const sortedDomains = Array.from(domainMap.keys()).sort((a, b) => {
            if (a === 'System Tables') return 1;
            if (b === 'System Tables') return -1;
            if (a === 'Core') return -1;
            if (b === 'Core') return 1;
            return a.localeCompare(b);
        });

        const displayNodes = [];
        const lanes = [];
        let cursorY = 40;
        let maxWorldX = LANE_HEADER_W + LANE_PAD_X * 2 + CARD_W;

        sortedDomains.forEach((domain, laneIdx) => {
            const members = domainMap.get(domain).sort((a, b) => {
                if (a.is_pivot !== b.is_pivot) return a.is_pivot ? 1 : -1;
                const degDiff = (inDegree.get(b.id) || 0) - (inDegree.get(a.id) || 0);
                if (degDiff !== 0) return degDiff;
                return String(a.table).localeCompare(String(b.table));
            });

            const colsInLane = Math.min(MAX_COLS, Math.max(1, members.length));
            const rowsCount = Math.ceil(members.length / colsInLane);
            const prepared = members.map((t) => {
                const cols = Array.isArray(t.columns) ? t.columns : [];
                const visibleCols = Math.min(12, cols.length) + (cols.length > 12 ? 1 : 0);
                const height = Math.max(96, 52 + visibleCols * 20 + 12);
                return {
                    id: t.id,
                    type: 'table',
                    label: t.table,
                    subtitle: t.model_name ? `Model: ${t.model_name}` : (t.is_pivot ? 'Pivot table' : 'Database table'),
                    file: t.file || '',
                    relative_file: t.relative_file || `db:${t.table}`,
                    line: t.line || 1,
                    origin: t.origin || 'app',
                    folder: t.folder || '',
                    isErdTableCard: true,
                    erdTable: t,
                    width: CARD_W,
                    height,
                    meta: {
                        fqcn: t.model_fqcn || t.table,
                        table: t.table,
                        model_name: t.model_name,
                        connection: t.connection,
                        migrated: t.migrated,
                        is_pivot: t.is_pivot,
                        is_system: t.is_system,
                        columns: cols,
                    },
                };
            });

            const rowHeights = [];
            for (let r = 0; r < rowsCount; r++) {
                let maxH = 100;
                for (let c = 0; c < colsInLane; c++) {
                    const item = prepared[r * colsInLane + c];
                    if (item && item.height > maxH) maxH = item.height;
                }
                rowHeights.push(maxH);
            }

            let yOffset = cursorY + LANE_PAD_Y;
            for (let r = 0; r < rowsCount; r++) {
                for (let c = 0; c < colsInLane; c++) {
                    const item = prepared[r * colsInLane + c];
                    if (!item) continue;
                    const x = LANE_HEADER_W + LANE_PAD_X + c * (CARD_W + COL_GAP);
                    item.x = x;
                    item.y = yOffset;
                    maxWorldX = Math.max(maxWorldX, x + CARD_W + LANE_PAD_X);
                    displayNodes.push(item);
                }
                yOffset += rowHeights[r] + ROW_GAP;
            }

            const laneHeight = Math.max(140, (yOffset - ROW_GAP + LANE_PAD_Y) - cursorY);
            lanes.push({
                key: domain,
                label: domain,
                index: laneIdx,
                x: 20,
                y: cursorY,
                width: 0,
                height: laneHeight,
                nodeCount: members.length,
                vendorOnly: false,
                isShared: domain === 'System Tables',
                collapsed: false,
            });
            cursorY += laneHeight + LANE_GAP;
        });

        const totalWidth = Math.max(720, maxWorldX - 20);
        lanes.forEach((l) => {
            l.width = totalWidth;
        });

        return {
            displayNodes,
            displayEdges: visibleRelations,
            groups: [],
            lanes,
            columns: [],
            contractsRail: null,
            contractsPanels: [],
            contracts: null,
            layerSkipEdgeIds: new Set(),
        };
    }

    globalScope.UsimDesignMapGraph = {
        LAYER_DEFINITIONS,
        GRID_SIZE,
        NODE_PORTS,
        snapToGrid,
        computeSliceAuxCardHeight,
        getNodePortPosition,
        computePortEdgePath,
        assignEdgePorts,
        computeEdgePath,
        computeOrthogonalEdgePath,
        filterGraph,
        buildDisplayGraph,
        computeFocusSet,
        applyAutoLayout,
        resolveNodeDomain,
        computeContractsMetadata,
        isLayerSkipEdge,
        isSyntheticVendorOnly,
        pickDefaultSliceDomain,
        computeLayeredMatrixLayout,
        computeUserFlowLayout,
        computeVerticalSliceLayout,
        computeClassDiagramLayout,
        computeDataModelLayout,
        normalizeFolderName,
        findSimilarFolder,
        collectAvailableFolders,
        composeArtifactName,
        buildArtifactPreview,
        slugifyEnumCase,
        suggestEnumValue,
        CRUD_FIELD_TYPE_GROUPS,
        CRUD_IMAGE_ASPECT_PRESETS,
        CRUD_PATTERN_PRESETS,
        getCrudFieldTypeCapabilities,
        suggestFieldTypeFromName,
        suggestRelationFieldName,
        serializeCrudFieldRow,
        serializeCrudFieldsSpec,
    };

    if (typeof document === 'undefined' || !globalScope.USIM_DESIGN_MAP_BOOT) {
        return;
    }

    const boot = globalScope.USIM_DESIGN_MAP_BOOT;
    const SVG_NS = 'http://www.w3.org/2000/svg';
    const AUTO_SAVE_DELAY_MS = 700;

    function readStoredPerspective() {
        try {
            const val = globalScope.localStorage?.getItem('usim_dm_perspective');
            if (['layered', 'flow', 'slice', 'classes', 'data_model', 'free'].includes(val)) return val;
        } catch (_err) { /* ignore */ }
        return 'layered';
    }

    function writeStoredPerspective(val) {
        try {
            globalScope.localStorage?.setItem('usim_dm_perspective', val);
        } catch (_err) { /* ignore */ }
    }

    function readStoredSnapToGrid() {
        try {
            const val = globalScope.localStorage?.getItem('usim_dm_snap_to_grid');
            if (val === '0' || val === 'false') return false;
        } catch (_err) { /* ignore */ }
        return true;
    }

    function writeStoredSnapToGrid(val) {
        try {
            globalScope.localStorage?.setItem('usim_dm_snap_to_grid', val ? '1' : '0');
        } catch (_err) { /* ignore */ }
    }

    const state = {
        nodes: [],
        edges: [],
        models: [],
        dataModel: { tables: [], relations: [] },
        showSystemTables: false,
        edgeLabelOverrides: {},
        edgePorts: {},
        manualEdges: [],
        manualStores: [],
        folders: [],
        activeFolder: '',
        viewport: { x: 40, y: 40, zoom: 0.9 },
        freeViewport: null,
        view: {
            vendor_mode: 'hidden',
            group_by_folder: true,
            show_testing: false,
            spotlight: true,
        },
        perspective: readStoredPerspective(),
        snapToGrid: readStoredSnapToGrid(),
        collapsedLanes: {},
        sliceTarget: null,
        showSliceDtoLinks: false,
        highlightLayerSkips: false,
        hoveredNodeId: null,
        groups: {},
        activeLayers: new Set(['screen', 'request', 'dto', 'enum', 'service', 'provider', 'repository', 'datastore']),
        search: '',
        selectedNodeId: null,
        selectedGroupId: null,
        selectedEdgeId: null,
        lastDisplay: { displayNodes: [], displayEdges: [], groups: [], lanes: [], columns: [], contractsRail: null, contractsPanels: [], nodeToDisplayId: new Map(), contracts: null, layerSkipEdgeIds: new Set(), portAssignments: new Map() },
        tool: 'select',
        connectFromId: null,
        connectFromPort: null,
        dirty: false,
        isSaving: false,
        pendingSave: false,
        changeSeq: 0,
        activeScaffoldKind: null,
        hasSavedMap: false,
    };

    const el = {
        search: document.getElementById('dm-search'),
        dirtyBadge: document.getElementById('dm-dirty-badge'),
        saveStatus: document.getElementById('dm-save-status'),
        perspectiveMode: document.getElementById('dm-perspective-mode'),
        filters: document.getElementById('dm-filters'),
        vendorMode: document.getElementById('dm-vendor-mode'),
        toggleFolders: document.getElementById('dm-toggle-folders'),
        collapseAll: document.getElementById('dm-collapse-all'),
        expandAll: document.getElementById('dm-expand-all'),
        toggleTesting: document.getElementById('dm-toggle-testing'),
        toggleSpotlight: document.getElementById('dm-toggle-spotlight'),
        toggleSnap: document.getElementById('dm-toggle-snap'),
        zoomOut: document.getElementById('dm-zoom-out'),
        zoomIn: document.getElementById('dm-zoom-in'),
        zoomLabel: document.getElementById('dm-zoom-label'),
        fitBtn: document.getElementById('dm-fit-btn'),
        autoLayoutBtn: document.getElementById('dm-autolayout-btn'),
        themeToggle: document.getElementById('dm-theme-toggle'),
        refreshBtn: document.getElementById('dm-refresh-btn'),
        saveBtn: document.getElementById('dm-save-btn'),
        toolSelect: document.getElementById('dm-tool-select'),
        toolConnect: document.getElementById('dm-tool-connect'),
        foldersList: document.getElementById('dm-folders-list'),
        newFolderBtn: document.getElementById('dm-new-folder-btn'),
        summary: document.getElementById('dm-summary'),
        stage: document.getElementById('dm-stage'),
        world: document.getElementById('dm-world'),
        backdropLayer: document.getElementById('dm-backdrop-layer'),
        groupsLayer: document.getElementById('dm-groups-layer'),
        edgesSvg: document.getElementById('dm-edges-svg'),
        nodesLayer: document.getElementById('dm-nodes-layer'),
        sliceBanner: document.getElementById('dm-slice-banner'),
        archBar: document.getElementById('dm-arch-bar'),
        hintBar: document.getElementById('dm-hint-bar'),
        inspectorBadge: document.getElementById('dm-inspector-badge'),
        inspectorBody: document.getElementById('dm-inspector-body'),
        designerModal: document.getElementById('dm-designer-modal'),
        designerBack: document.getElementById('dm-designer-back'),
        designerTitle: document.getElementById('dm-designer-title'),
        designerLiveLink: document.getElementById('dm-designer-live-link'),
        designerFrame: document.getElementById('dm-designer-frame'),
        scaffoldModal: document.getElementById('dm-scaffold-modal'),
        scaffoldTitle: document.getElementById('dm-scaffold-title'),
        scaffoldClose: document.getElementById('dm-scaffold-close'),
        scaffoldCancel: document.getElementById('dm-scaffold-cancel'),
        scaffoldSubmit: document.getElementById('dm-scaffold-submit'),
        scaffoldFields: document.getElementById('dm-scaffold-fields'),
        toast: document.getElementById('dm-toast'),
    };

    let toastTimer = null;
    let autoSaveTimer = null;
    let savedStatusTimer = null;
    let activeSavePromise = null;
    let suppressNextClick = false;
    function showToast(msg, type = 'info', durationMs = 3800) {
        if (!el.toast) return;
        el.toast.textContent = msg;
        el.toast.className = `usim-dm-toast is-${type}`;
        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.toast.hidden = true; }, durationMs);
    }

    function showEditorLaunchToast(message, editorUrl, targetPath) {
        if (!el.toast) return;
        el.toast.innerHTML = '';
        el.toast.className = 'usim-dm-toast is-info';

        const textSpan = document.createElement('span');
        textSpan.textContent = message;
        el.toast.appendChild(textSpan);

        if (parseSafeEditorScheme(editorUrl)) {
            const openLink = document.createElement('a');
            openLink.href = editorUrl;
            openLink.className = 'usim-dm-toast-action';
            openLink.textContent = 'Open in IDE';
            el.toast.appendChild(openLink);
        }

        const copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'usim-dm-toast-action';
        copyBtn.textContent = 'Copy path';
        copyBtn.addEventListener('click', () => {
            navigator.clipboard?.writeText(targetPath).catch(() => {});
            copyBtn.textContent = 'Copied';
            setTimeout(() => { copyBtn.textContent = 'Copy path'; }, 1500);
        });
        el.toast.appendChild(copyBtn);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'usim-dm-toast-close';
        closeBtn.setAttribute('aria-label', 'Dismiss');
        closeBtn.textContent = '✕';
        closeBtn.addEventListener('click', () => {
            clearTimeout(toastTimer);
            el.toast.hidden = true;
        });
        el.toast.appendChild(closeBtn);

        el.toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.toast.hidden = true; }, 7500);
    }

    function setSaveStatus(mode, text = '') {
        clearTimeout(savedStatusTimer);
        if (!el.saveStatus) return;
        if (mode === 'idle') {
            el.saveStatus.hidden = true;
            el.saveStatus.textContent = '';
            el.saveStatus.className = 'usim-dm-save-status';
            return;
        }
        el.saveStatus.textContent = text;
        el.saveStatus.className = `usim-dm-save-status is-${mode}`;
        el.saveStatus.hidden = false;
        if (mode === 'saved') {
            savedStatusTimer = setTimeout(() => {
                if (!state.dirty && !state.isSaving) {
                    el.saveStatus.hidden = true;
                }
            }, 2500);
        }
    }

    function scheduleAutoSave() {
        clearTimeout(autoSaveTimer);
        autoSaveTimer = setTimeout(() => {
            autoSaveTimer = null;
            saveMapLayout({ silent: true });
        }, AUTO_SAVE_DELAY_MS);
    }

    function syncManualStorePosition(node) {
        if (!node || !node.manual) return;
        const store = state.manualStores.find((s) => s.id === node.id);
        if (store) {
            store.x = Math.round(node.x);
            store.y = Math.round(node.y);
        }
    }

    function markDirty(options = {}) {
        state.changeSeq += 1;
        state.dirty = true;
        if (el.dirtyBadge) el.dirtyBadge.hidden = false;
        if (el.saveBtn && !state.isSaving) el.saveBtn.disabled = false;
        if (el.saveStatus && el.saveStatus.classList.contains('is-saved')) {
            setSaveStatus('idle');
        }
        if (options.autoSave !== false) {
            scheduleAutoSave();
        }
    }

    function clearDirty() {
        clearTimeout(autoSaveTimer);
        autoSaveTimer = null;
        state.dirty = false;
        if (el.dirtyBadge) el.dirtyBadge.hidden = true;
        if (el.saveBtn) el.saveBtn.disabled = true;
    }

    async function flushPendingSave() {
        if (autoSaveTimer !== null) {
            clearTimeout(autoSaveTimer);
            autoSaveTimer = null;
        }
        if (state.dirty) {
            await saveMapLayout({ silent: true });
        } else if (activeSavePromise) {
            await activeSavePromise;
        }
    }

    async function apiFetch(path, options = {}) {
        const headers = {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': boot.csrfToken } : {}),
            ...(options.headers || {}),
        };
        const resp = await fetch(`${boot.apiBase}${path}`, { ...options, headers });
        const data = await resp.json().catch(() => ({}));
        if (!resp.ok) {
            throw new Error(data.error || `Request failed (${resp.status})`);
        }
        return data;
    }

    function syncViewControls() {
        el.perspectiveMode?.querySelectorAll('[data-perspective]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-perspective') === state.perspective);
        });
        el.vendorMode?.querySelectorAll('[data-vendor-mode]').forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-vendor-mode') === state.view.vendor_mode);
        });
        el.toggleFolders?.classList.toggle('is-active', Boolean(state.view.group_by_folder));
        el.toggleTesting?.classList.toggle('is-active', Boolean(state.view.show_testing));
        el.toggleSpotlight?.classList.toggle('is-active', Boolean(state.view.spotlight));
        if (el.toggleSnap) {
            el.toggleSnap.hidden = state.perspective !== 'free';
            el.toggleSnap.classList.toggle('is-active', Boolean(state.snapToGrid));
        }
        el.stage?.classList.toggle('is-structured-view', state.perspective !== 'free');
        if (el.sliceBanner) {
            el.sliceBanner.hidden = state.perspective !== 'slice';
        }
    }

    function runFolderAutoLayout() {
        const updatedGroupPos = {};
        state.nodes = applyAutoLayout(state.nodes, {
            groupByFolder: state.view.group_by_folder,
            groupState: state.groups,
            autoCollapseMin: 2,
            onGroupPositions: (positions) => {
                Object.assign(updatedGroupPos, positions);
            },
        });
        if (state.snapToGrid) {
            state.nodes.forEach((n) => {
                n.x = snapToGrid(n.x);
                n.y = snapToGrid(n.y);
                syncManualStorePosition(n);
            });
            Object.entries(updatedGroupPos).forEach(([gid, pos]) => {
                state.groups[gid] = { ...(state.groups[gid] || {}), x: snapToGrid(pos.x), y: snapToGrid(pos.y) };
            });
        } else {
            state.nodes.forEach((n) => syncManualStorePosition(n));
            Object.entries(updatedGroupPos).forEach(([gid, pos]) => {
                state.groups[gid] = { ...(state.groups[gid] || {}), x: pos.x, y: pos.y };
            });
        }
    }

    function applyGraphData(data, preserveViewport = false) {
        state.nodes = Array.isArray(data.nodes) ? data.nodes : [];
        state.edges = Array.isArray(data.edges) ? data.edges : [];
        state.models = Array.isArray(data.models) ? data.models : [];
        state.dataModel = data.data_model && typeof data.data_model === 'object'
            ? {
                tables: Array.isArray(data.data_model.tables) ? data.data_model.tables : [],
                relations: Array.isArray(data.data_model.relations) ? data.data_model.relations : [],
            }
            : { tables: [], relations: [] };
        state.hasSavedMap = Boolean(data.has_saved_map);

        if (data.view && typeof data.view === 'object') {
            state.view = {
                vendor_mode: ['hidden', 'referenced', 'all'].includes(data.view.vendor_mode) ? data.view.vendor_mode : 'hidden',
                group_by_folder: data.view.group_by_folder !== undefined ? Boolean(data.view.group_by_folder) : true,
                show_testing: Boolean(data.view.show_testing),
                spotlight: data.view.spotlight !== undefined ? Boolean(data.view.spotlight) : true,
            };
        }
        state.groups = data.groups && typeof data.groups === 'object' ? { ...data.groups } : {};
        state.folders = Array.isArray(data.folders) ? [...data.folders] : [];

        state.manualEdges = state.edges.filter((e) => e.manual).map((e) => ({
            id: e.id,
            from: e.from,
            to: e.to,
            label: e.default_label || e.label,
            kind: e.kind || 'manual',
        }));
        state.manualStores = state.nodes.filter((n) => n.manual).map((n) => ({
            id: n.id,
            label: n.label,
            subtitle: n.subtitle || '',
            store_kind: n.meta?.store_kind || 'external',
            connection: n.meta?.connection || '',
            offline: Boolean(n.meta?.offline),
            ephemeral: Boolean(n.meta?.ephemeral),
            x: n.x,
            y: n.y,
        }));
        state.edgeLabelOverrides = {};
        state.edges.forEach((e) => {
            if (!e.manual && e.label && e.label !== e.default_label) {
                state.edgeLabelOverrides[e.id] = e.label;
            }
        });
        state.edgePorts = data.edge_ports && typeof data.edge_ports === 'object'
            ? { ...data.edge_ports }
            : {};

        if (!state.hasSavedMap) {
            runFolderAutoLayout();
        }

        if (data.viewport) {
            const loadedVp = {
                x: Number(data.viewport.x) || 0,
                y: Number(data.viewport.y) || 0,
                zoom: Number(data.viewport.zoom) || 1,
            };
            if (state.hasSavedMap) {
                state.freeViewport = { ...loadedVp };
            }
            if (!preserveViewport) {
                state.viewport = { ...loadedVp };
            }
        }

        syncViewControls();
        renderFoldersList();
        renderSummary(data.summary || {});
        applyViewportTransform();
        renderGraph();
        renderInspector();
    }

    async function loadGraph(preserveViewport = false) {
        const data = await apiFetch('');
        applyGraphData(data, preserveViewport);
        clearDirty();
        if ((!data.has_saved_map || state.perspective !== 'free') && !preserveViewport) {
            fitToView();
        }
    }

    function renderFoldersList() {
        if (!el.foldersList) return;
        const folders = collectAvailableFolders(state.nodes, state.folders, {
            showTesting: state.view.show_testing,
        });
        el.foldersList.innerHTML = '';

        if (folders.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'usim-dm-folders-empty';
            empty.textContent = 'No folders yet. Click "+ New" to declare reusable modules/domains.';
            el.foldersList.appendChild(empty);
            return;
        }

        folders.forEach((f) => {
            const chip = document.createElement('div');
            chip.className = 'usim-dm-folder-chip';
            if (state.activeFolder && state.activeFolder.toLowerCase() === f.name.toLowerCase()) {
                chip.classList.add('is-active');
            }
            chip.title = state.activeFolder === f.name
                ? `Active default folder (${f.name}). Click to clear.`
                : `Click to preselect "${f.name}" when creating artifacts`;

            const lbl = document.createElement('span');
            lbl.className = 'usim-dm-folder-chip-label';
            lbl.textContent = `📁 ${f.name}`;
            chip.appendChild(lbl);

            const cnt = document.createElement('span');
            cnt.className = 'usim-dm-folder-chip-count';
            cnt.textContent = String(f.count);
            chip.appendChild(cnt);

            chip.addEventListener('click', () => {
                state.activeFolder = state.activeFolder === f.name ? '' : f.name;
                renderFoldersList();
                if (state.activeFolder) {
                    showToast(`Default folder set to "${state.activeFolder}" for new artifacts.`, 'info', 2200);
                }
            });

            if (f.declared && f.count === 0) {
                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'usim-dm-folder-chip-del';
                del.title = `Remove empty declared folder "${f.name}" from usim-map.yaml`;
                del.textContent = '×';
                del.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    state.folders = state.folders.filter((item) => item.toLowerCase() !== f.name.toLowerCase());
                    if (state.activeFolder.toLowerCase() === f.name.toLowerCase()) {
                        state.activeFolder = '';
                    }
                    markDirty();
                    renderFoldersList();
                });
                chip.appendChild(del);
            }

            el.foldersList.appendChild(chip);
        });
    }

    function renderSummary(summary) {
        const rows = [
            ['Screens', summary.screen || 0],
            ['Requests', summary.request || 0],
            ['DTOs', summary.dto || 0],
            ['Enums', summary.enum || 0],
            ['Services', summary.service || 0],
            ['Providers', summary.provider || 0],
            ['Repositories', summary.repository || 0],
            ['Data Stores', summary.datastore || 0],
            ['Vendor', summary.vendor || 0],
            ['Testing', summary.testing || 0],
            ['Relations', summary.edges || 0],
        ];
        el.summary.innerHTML = rows.map(([k, v]) => `<div>${k}: <strong>${v}</strong></div>`).join('');
    }

    function applyViewportTransform() {
        const zoom = state.viewport.zoom;
        el.world.style.transform = `translate(${state.viewport.x}px, ${state.viewport.y}px) scale(${zoom})`;
        el.world.classList.toggle('is-lod-low', zoom < 0.58);
        el.world.classList.toggle('is-lod-far', zoom < 0.35);
        el.zoomLabel.textContent = `${Math.round(zoom * 100)}%`;
        if (el.stage && el.stage.style) {
            const step = Math.max(6, GRID_SIZE * zoom);
            el.stage.style.backgroundSize = `${step}px ${step}px`;
            el.stage.style.backgroundPosition = `${state.viewport.x}px ${state.viewport.y}px`;
        }
    }

    function fitToView() {
        const items = state.lastDisplay.displayNodes.length > 0 ? state.lastDisplay.displayNodes : state.nodes;
        let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        items.forEach((n) => {
            const w = Number(n.width) || NODE_WIDTH;
            const h = Number(n.height) || NODE_HEIGHT;
            minX = Math.min(minX, n.x);
            minY = Math.min(minY, n.y);
            maxX = Math.max(maxX, n.x + w);
            maxY = Math.max(maxY, n.y + h);
        });
        (state.lastDisplay.columns || []).forEach((c) => {
            minX = Math.min(minX, c.x);
            minY = Math.min(minY, c.y);
            maxX = Math.max(maxX, c.x + c.width);
            maxY = Math.max(maxY, c.y + c.height);
        });
        (state.lastDisplay.lanes || []).forEach((l) => {
            minX = Math.min(minX, l.x);
            minY = Math.min(minY, l.y);
            maxX = Math.max(maxX, l.x + l.width);
            maxY = Math.max(maxY, l.y + l.height);
        });
        if (state.lastDisplay.contractsRail) {
            const r = state.lastDisplay.contractsRail;
            minX = Math.min(minX, r.x);
            minY = Math.min(minY, r.y);
            maxX = Math.max(maxX, r.x + r.width);
            maxY = Math.max(maxY, r.y + r.height);
        }
        if (!Number.isFinite(minX) || !Number.isFinite(maxX)) return;
        const pad = 54;
        const rect = el.stage.getBoundingClientRect();
        const w = Math.max(100, maxX - minX + pad * 2);
        const h = Math.max(100, maxY - minY + pad * 2);
        const zoom = Math.max(0.22, Math.min(1.15, Math.min(rect.width / w, rect.height / h)));
        state.viewport.zoom = zoom;
        state.viewport.x = (rect.width - w * zoom) / 2 - (minX - pad) * zoom;
        state.viewport.y = (rect.height - h * zoom) / 2 - (minY - pad) * zoom;
        applyViewportTransform();
    }

    function toggleGroupCollapse(groupId, nextCollapsed) {
        const group = state.lastDisplay.groups.find((g) => g.id === groupId);
        if (!group) return;

        const entry = { ...(state.groups[groupId] || {}) };
        if (nextCollapsed) {
            entry.collapsed = true;
            entry.x = Math.round(group.x + (group.collapsed ? 0 : 22));
            entry.y = Math.round(group.y + (group.collapsed ? 0 : 36));
        } else {
            entry.collapsed = false;
            // Arrange members cleanly in a mini-grid near the collapsed card position
            const members = state.nodes.filter((n) => n.group_id === groupId);
            const originX = Number.isFinite(entry.x) ? Number(entry.x) : group.x;
            const originY = Number.isFinite(entry.y) ? Number(entry.y) : group.y;
            const xs = new Set(members.map((m) => Math.round(m.x)));
            const ys = new Set(members.map((m) => Math.round(m.y)));
            if (members.length > 1 && (xs.size === 1 && ys.size <= 2 || Math.abs(Math.max(...ys) - Math.min(...ys)) < 16)) {
                const cols = members.length >= 4 ? 2 : 1;
                members.forEach((m, idx) => {
                    const r = Math.floor(idx / cols);
                    const c = idx % cols;
                    m.x = Math.round(originX + 20 + c * (NODE_WIDTH + 20));
                    m.y = Math.round(originY + 36 + r * (NODE_HEIGHT + 22));
                });
            }
        }
        state.groups[groupId] = entry;
        if (nextCollapsed && state.selectedNodeId && group.memberIds.includes(state.selectedNodeId)) {
            state.selectedNodeId = null;
            state.selectedGroupId = groupId;
        }
        markDirty();
        renderGraph();
        renderInspector();
    }

    function setAllGroupsCollapsed(collapsed) {
        const filtered = filterGraph(state.nodes, state.edges, state.activeLayers, state.search, {
            vendorMode: state.view.vendor_mode,
            showTesting: state.view.show_testing,
        });
        const seen = new Set();
        filtered.nodes.forEach((n) => {
            if (n.group_id && !seen.has(n.group_id)) {
                seen.add(n.group_id);
                state.groups[n.group_id] = { ...(state.groups[n.group_id] || {}), collapsed };
            }
        });
        if (collapsed && state.selectedNodeId) {
            state.selectedNodeId = null;
        }
        markDirty();
        renderGraph();
        renderInspector();
    }

    function openVerticalSlice(target) {
        state.sliceTarget = target;
        state.perspective = 'slice';
        state.selectedNodeId = target?.kind === 'node' ? target.id : null;
        state.selectedGroupId = null;
        state.selectedEdgeId = null;
        writeStoredPerspective('slice');
        syncViewControls();
        renderGraph();
        renderInspector();
        fitToView();
    }

    function clearAuxiliaryHighlights() {
        el.nodesLayer.querySelectorAll('.is-dto-revealed').forEach((n) => n.classList.remove('is-dto-revealed'));
        el.edgesSvg.querySelectorAll('.is-dto-revealed').forEach((e) => e.classList.remove('is-dto-revealed'));
    }

    function applyAuxLinkHighlight(auxIds) {
        clearAuxiliaryHighlights();
        if (!Array.isArray(auxIds) || auxIds.length === 0 || state.perspective !== 'slice') return;
        const targetAuxSet = new Set(auxIds);
        const linkedNodes = new Set(targetAuxSet);

        state.lastDisplay.displayEdges.forEach((e) => {
            if (!e.isAuxiliaryEdge) return;
            if (targetAuxSet.has(e.from) || targetAuxSet.has(e.to)) {
                linkedNodes.add(e.from);
                linkedNodes.add(e.to);
                const edgeEl = el.edgesSvg.querySelector(`.usim-dm-edge-group[data-edge-id="${CSS.escape(e.id)}"]`);
                if (edgeEl) edgeEl.classList.add('is-dto-revealed');
            }
        });

        linkedNodes.forEach((nid) => {
            const card = el.nodesLayer.querySelector(`.usim-dm-node[data-node-id="${CSS.escape(nid)}"]`);
            if (card) card.classList.add('is-dto-revealed');
        });
    }

    function applyHoverSpotlight(hoverNodeId) {
        state.hoveredNodeId = hoverNodeId || null;
        if (!hoverNodeId) {
            clearAuxiliaryHighlights();
            el.world.classList.remove('is-hover-spotlight');
            el.nodesLayer.querySelectorAll('.is-hover-focused,.is-hover-upstream,.is-hover-downstream').forEach((n) => {
                n.classList.remove('is-hover-focused', 'is-hover-upstream', 'is-hover-downstream');
            });
            el.groupsLayer.querySelectorAll('.is-hover-focused').forEach((g) => g.classList.remove('is-hover-focused'));
            el.edgesSvg.querySelectorAll('.is-hover-focused,.is-hover-upstream,.is-hover-downstream').forEach((e) => {
                e.classList.remove('is-hover-focused', 'is-hover-upstream', 'is-hover-downstream');
            });
            return;
        }

        const hoveredDisp = state.lastDisplay.displayNodes.find((n) => n.id === hoverNodeId);
        if (state.perspective === 'slice' && hoveredDisp && isAuxiliaryType(hoveredDisp.type)) {
            applyAuxLinkHighlight([hoverNodeId]);
        } else {
            clearAuxiliaryHighlights();
        }

        if (!state.view.spotlight || state.selectedNodeId || state.selectedGroupId || state.selectedEdgeId) {
            el.world.classList.remove('is-hover-spotlight');
            el.nodesLayer.querySelectorAll('.is-hover-focused,.is-hover-upstream,.is-hover-downstream').forEach((n) => {
                n.classList.remove('is-hover-focused', 'is-hover-upstream', 'is-hover-downstream');
            });
            el.groupsLayer.querySelectorAll('.is-hover-focused').forEach((g) => g.classList.remove('is-hover-focused'));
            el.edgesSvg.querySelectorAll('.is-hover-focused,.is-hover-upstream,.is-hover-downstream').forEach((e) => {
                e.classList.remove('is-hover-focused', 'is-hover-upstream', 'is-hover-downstream');
            });
            return;
        }

        const focus = computeFocusSet(
            hoverNodeId,
            null,
            state.lastDisplay.displayNodes,
            state.lastDisplay.displayEdges,
            state.lastDisplay.groups,
            { transitive: true },
        );
        if (!focus.active) return;

        el.world.classList.add('is-hover-spotlight');
        el.nodesLayer.querySelectorAll('.usim-dm-node').forEach((card) => {
            const id = card.dataset.nodeId;
            card.classList.toggle('is-hover-focused', focus.nodeIds.has(id));
            card.classList.toggle('is-hover-upstream', focus.upstreamNodeIds.has(id));
            card.classList.toggle('is-hover-downstream', focus.downstreamNodeIds.has(id));
        });
        el.groupsLayer.querySelectorAll('.usim-dm-group-frame').forEach((frame) => {
            frame.classList.toggle('is-hover-focused', focus.groupIds.has(frame.dataset.groupId));
        });
        el.edgesSvg.querySelectorAll('.usim-dm-edge-group').forEach((edgeEl) => {
            const id = edgeEl.dataset.edgeId;
            edgeEl.classList.toggle('is-hover-focused', focus.edgeIds.has(id));
            edgeEl.classList.toggle('is-hover-upstream', focus.upstreamEdgeIds.has(id));
            edgeEl.classList.toggle('is-hover-downstream', focus.downstreamEdgeIds.has(id));
        });
    }

    function listAvailableDomains() {
        const execSet = new Set(LAYER_DEFINITIONS.map((l) => l.key));
        const domains = new Set();
        const opts = { vendorMode: state.view.vendor_mode, showTesting: state.view.show_testing };
        state.nodes.forEach((n) => {
            if (!execSet.has(n.type)) return;
            if (isNodeHiddenByVendorMode(n, state.nodes, state.edges, opts.vendorMode, opts.showTesting)) return;
            domains.add(resolveNodeDomain(n, state.nodes, state.edges, opts));
        });
        return Array.from(domains).sort((a, b) => a.localeCompare(b));
    }

    function ensureValidSliceTarget() {
        const availableDomains = listAvailableDomains();
        const vendorMode = state.view.vendor_mode;
        const showTesting = state.view.show_testing;

        if (state.sliceTarget?.kind === 'node') {
            const targetNode = state.nodes.find((n) => n.id === state.sliceTarget.id);
            if (targetNode && !isNodeHiddenByVendorMode(targetNode, state.nodes, state.edges, vendorMode, showTesting)) {
                return state.sliceTarget;
            }
        } else if (state.sliceTarget?.kind === 'domain' && availableDomains.includes(state.sliceTarget.domain)) {
            return state.sliceTarget;
        }

        const selectedNode = state.nodes.find((n) => n.id === state.selectedNodeId);
        if (selectedNode && !isNodeHiddenByVendorMode(selectedNode, state.nodes, state.edges, vendorMode, showTesting)) {
            state.sliceTarget = { kind: 'node', id: selectedNode.id };
        } else {
            state.sliceTarget = { kind: 'domain', domain: pickDefaultSliceDomain(availableDomains) };
        }
        return state.sliceTarget;
    }

    function renderSliceBanner(display) {
        if (!el.sliceBanner) return;
        if (state.perspective !== 'slice') {
            el.sliceBanner.hidden = true;
            return;
        }
        el.sliceBanner.hidden = false;
        el.sliceBanner.innerHTML = '';

        const label = document.createElement('strong');
        label.textContent = '🔬 Vertical Slice:';

        const select = document.createElement('select');
        select.className = 'usim-dm-slice-select';

        const domainGroup = document.createElement('optgroup');
        domainGroup.label = 'Feature Domains';
        listAvailableDomains().forEach((domain) => {
            const opt = document.createElement('option');
            opt.value = `domain:${domain}`;
            opt.textContent = `📁 ${domain}`;
            if (state.sliceTarget?.kind === 'domain' && state.sliceTarget.domain === domain) opt.selected = true;
            domainGroup.appendChild(opt);
        });
        select.appendChild(domainGroup);

        const screenGroup = document.createElement('optgroup');
        screenGroup.label = 'Screens';
        state.nodes
            .filter((n) => n.type === 'screen' && !isNodeHiddenByVendorMode(n, state.nodes, state.edges, state.view.vendor_mode, state.view.show_testing))
            .sort((a, b) => String(a.label).localeCompare(String(b.label)))
            .forEach((s) => {
                const opt = document.createElement('option');
                opt.value = `node:${s.id}`;
                opt.textContent = `🖥 ${s.label}${isVendorNode(s) ? ' «vendor»' : ''}`;
                if (state.sliceTarget?.kind === 'node' && state.sliceTarget.id === s.id) opt.selected = true;
                screenGroup.appendChild(opt);
            });
        select.appendChild(screenGroup);

        select.addEventListener('change', () => {
            const val = select.value;
            if (val.startsWith('domain:')) {
                openVerticalSlice({ kind: 'domain', domain: val.slice(7) });
            } else if (val.startsWith('node:')) {
                openVerticalSlice({ kind: 'node', id: val.slice(5) });
            }
        });

        const stats = document.createElement('span');
        stats.className = 'usim-dm-slice-stats';
        const ss = display.sliceStats || {};
        const execN = ss.executionNodes || 0;
        const dtoN = ss.dtos || 0;
        const provN = ss.providers || 0;
        const edgeN = ss.edges || 0;
        stats.textContent = `${execN} ${execN === 1 ? 'class' : 'classes'} · ${dtoN} ${dtoN === 1 ? 'DTO' : 'DTOs'} · ${provN} ${provN === 1 ? 'provider' : 'providers'} · ${edgeN} ${edgeN === 1 ? 'link' : 'links'}`;

        const flowTip = document.createElement('span');
        flowTip.className = 'usim-dm-slice-flow-tip';
        flowTip.textContent = 'L → R';
        flowTip.title = 'Execution flows left → right (Presentation → Boundary → Application → Persistence → Data Stores). Hover any DTO card or 📦 badge to trace its data contract links.';

        const dtoToggleBtn = document.createElement('button');
        dtoToggleBtn.type = 'button';
        dtoToggleBtn.id = 'dm-slice-dto-links-toggle';
        dtoToggleBtn.className = 'usim-dm-filter';
        dtoToggleBtn.classList.toggle('is-active', Boolean(state.showSliceDtoLinks));
        dtoToggleBtn.textContent = '📦 Show DTO links';
        dtoToggleBtn.title = 'Always show dashed lines connecting DTO/Provider cards to their layers';
        dtoToggleBtn.addEventListener('click', () => {
            state.showSliceDtoLinks = !state.showSliceDtoLinks;
            dtoToggleBtn.classList.toggle('is-active', state.showSliceDtoLinks);
            el.world.classList.toggle('is-show-dto-links', state.showSliceDtoLinks);
        });

        const backBtn = document.createElement('button');
        backBtn.type = 'button';
        backBtn.className = 'usim-dm-btn';
        backBtn.textContent = '← Layered';
        backBtn.addEventListener('click', () => {
            state.perspective = 'layered';
            writeStoredPerspective('layered');
            syncViewControls();
            renderGraph();
            fitToView();
        });

        el.sliceBanner.append(label, select, stats, flowTip, dtoToggleBtn, backBtn);
    }

    function renderArchBar(display) {
        if (!el.archBar) return;
        el.archBar.innerHTML = '';

        const countSpan = document.createElement('span');
        countSpan.className = 'usim-dm-slice-stats';
        countSpan.textContent = `${display.displayNodes.length} visible · ${display.displayEdges.length} edges`;
        el.archBar.appendChild(countSpan);

        if (state.perspective === 'flow') {
            const mItem = document.createElement('span');
            mItem.className = 'usim-dm-legend-item';
            mItem.innerHTML = '<span class="usim-dm-legend-line is-downstream"></span> navigates';
            const dItem = document.createElement('span');
            dItem.className = 'usim-dm-legend-item';
            dItem.innerHTML = '<span class="usim-dm-legend-line is-modal"></span> modal';
            el.archBar.append(mItem, dItem);
        } else if (state.perspective === 'classes') {
            const extItem = document.createElement('span');
            extItem.className = 'usim-dm-legend-item';
            extItem.innerHTML = '<span class="usim-dm-legend-line is-upstream"></span> extends';
            const assocItem = document.createElement('span');
            assocItem.className = 'usim-dm-legend-item';
            assocItem.innerHTML = '<span class="usim-dm-legend-line is-downstream"></span> association';
            const depItem = document.createElement('span');
            depItem.className = 'usim-dm-legend-item';
            depItem.innerHTML = '<span class="usim-dm-legend-line is-dashed"></span> dependency';
            el.archBar.append(extItem, assocItem, depItem);
        } else if (state.perspective === 'data_model') {
            const fkItem = document.createElement('span');
            fkItem.className = 'usim-dm-legend-item';
            fkItem.innerHTML = '<span class="usim-dm-legend-line is-erd"></span> 1:N / 1:1 FK';
            const mnItem = document.createElement('span');
            mnItem.className = 'usim-dm-legend-item';
            mnItem.innerHTML = '<span class="usim-dm-legend-line is-modal"></span> N:M pivot';
            const sysBtn = document.createElement('button');
            sysBtn.type = 'button';
            sysBtn.id = 'dm-toggle-system-tables';
            sysBtn.className = 'usim-dm-filter';
            sysBtn.classList.toggle('is-active', Boolean(state.showSystemTables));
            sysBtn.textContent = '⚙ System Tables';
            sysBtn.title = 'Show/hide Laravel internal tables (migrations, cache, jobs, sessions)';
            sysBtn.addEventListener('click', () => {
                state.showSystemTables = !state.showSystemTables;
                renderGraph();
                fitToView();
            });
            el.archBar.append(fkItem, mnItem, sysBtn);
        } else {
            const uItem = document.createElement('span');
            uItem.className = 'usim-dm-legend-item';
            uItem.innerHTML = '<span class="usim-dm-legend-line is-upstream"></span> upstream';
            const dItem = document.createElement('span');
            dItem.className = 'usim-dm-legend-item';
            dItem.innerHTML = '<span class="usim-dm-legend-line is-downstream"></span> downstream';
            el.archBar.append(uItem, dItem);
        }

        const skipCount = display.layerSkipEdgeIds ? display.layerSkipEdgeIds.size : 0;
        if (skipCount > 0 && state.perspective !== 'flow') {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'usim-dm-skip-btn';
            if (state.highlightLayerSkips) btn.classList.add('is-active');
            btn.textContent = `⚠ ${skipCount} layer skip${skipCount === 1 ? '' : 's'}`;
            btn.title = 'Highlight Screen → Repository/DataStore edges that bypass Service layer';
            btn.addEventListener('click', () => {
                state.highlightLayerSkips = !state.highlightLayerSkips;
                el.world.classList.toggle('is-skip-spotlight', state.highlightLayerSkips);
                btn.classList.toggle('is-active', state.highlightLayerSkips);
            });
            el.archBar.appendChild(btn);
        } else if (state.highlightLayerSkips) {
            state.highlightLayerSkips = false;
            el.world.classList.remove('is-skip-spotlight');
        }
    }

    function renderBackdrop(display) {
        if (!el.backdropLayer) return;
        el.backdropLayer.innerHTML = '';

        // Column bands & sticky-style headers
        (display.columns || []).forEach((col) => {
            const band = document.createElement('div');
            band.className = `usim-dm-col-band is-layer-${col.key}`;
            band.style.left = `${col.x}px`;
            band.style.top = `${col.y}px`;
            band.style.width = `${col.width}px`;
            band.style.height = `${col.height}px`;
            el.backdropLayer.appendChild(band);

            const hdr = document.createElement('div');
            hdr.className = `usim-dm-col-header is-layer-${col.key}`;
            hdr.style.left = `${col.x}px`;
            hdr.style.top = `${col.y}px`;
            hdr.style.width = `${col.width}px`;

            const titleRow = document.createElement('div');
            titleRow.className = 'usim-dm-col-header-title';
            const titleText = document.createElement('span');
            titleText.textContent = col.title;
            const countPill = document.createElement('span');
            countPill.className = 'usim-dm-col-header-count';
            countPill.textContent = String(col.count ?? 0);
            titleRow.append(titleText, countPill);

            const sub = document.createElement('div');
            sub.className = 'usim-dm-col-header-sub';
            sub.textContent = col.subtitle || '';

            hdr.append(titleRow, sub);
            el.backdropLayer.appendChild(hdr);
        });

        // Horizontal swimlanes
        (display.lanes || []).forEach((lane) => {
            const band = document.createElement('div');
            band.className = 'usim-dm-lane-band';
            if (lane.index % 2 === 1) band.classList.add('is-even');
            if (lane.vendorOnly) band.classList.add('is-vendor');
            if (lane.isShared) band.classList.add('is-shared');
            if (lane.collapsed) band.classList.add('is-collapsed');
            band.style.left = `${lane.x}px`;
            band.style.top = `${lane.y}px`;
            band.style.width = `${lane.width}px`;
            band.style.height = `${lane.height}px`;

            const hdr = document.createElement('div');
            hdr.className = 'usim-dm-lane-header';
            const titleRow = document.createElement('div');
            titleRow.className = 'usim-dm-lane-title-row';

            if (state.perspective === 'layered') {
                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'usim-dm-pkg-toggle';
                toggleBtn.title = lane.collapsed ? 'Expand swimlane' : 'Collapse swimlane';
                toggleBtn.textContent = lane.collapsed ? '▸' : '▾';
                toggleBtn.addEventListener('pointerdown', (ev) => ev.stopPropagation());
                toggleBtn.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    state.collapsedLanes[lane.key] = !lane.collapsed;
                    renderGraph();
                });
                titleRow.appendChild(toggleBtn);
            }

            const title = document.createElement('span');
            title.className = 'usim-dm-lane-title';
            title.textContent = lane.label;
            title.title = lane.label;
            titleRow.appendChild(title);

            const meta = document.createElement('div');
            meta.className = 'usim-dm-lane-meta';
            meta.textContent = `${lane.nodeCount} node${lane.nodeCount === 1 ? '' : 's'}${lane.vendorOnly ? ' · «vendor»' : ''}`;

            hdr.append(titleRow, meta);

            if (state.perspective === 'layered' && !lane.isShared && !lane.collapsed) {
                const acts = document.createElement('div');
                acts.className = 'usim-dm-lane-actions';
                const sliceBtn = document.createElement('button');
                sliceBtn.type = 'button';
                sliceBtn.className = 'usim-dm-lane-btn';
                sliceBtn.textContent = '🔬 Slice';
                sliceBtn.addEventListener('pointerdown', (ev) => ev.stopPropagation());
                sliceBtn.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    openVerticalSlice({ kind: 'domain', domain: lane.key });
                });
                acts.appendChild(sliceBtn);
                hdr.appendChild(acts);
            }

            band.appendChild(hdr);

            if (lane.collapsed && display.columns) {
                display.columns.forEach((col) => {
                    const c = lane.countsByLayer?.[col.key] || 0;
                    if (c === 0) return;
                    const sumEl = document.createElement('div');
                    sumEl.className = 'usim-dm-lane-summary';
                    sumEl.style.left = `${col.x}px`;
                    sumEl.style.width = `${col.width}px`;
                    sumEl.style.top = '0';
                    const pill = document.createElement('span');
                    pill.className = 'usim-dm-lane-summary-pill';
                    pill.textContent = `${c} ${col.key}${c === 1 ? '' : 's'}`;
                    sumEl.appendChild(pill);
                    band.appendChild(sumEl);
                });
            }

            el.backdropLayer.appendChild(band);
        });

        // Separate Bottom Panels (Vertical Slice) or unified auxiliary rail (Layered view)
        if (Array.isArray(display.contractsPanels) && display.contractsPanels.length > 0) {
            display.contractsPanels.forEach((p) => {
                const panel = document.createElement('div');
                panel.className = `usim-dm-contracts-panel is-kind-${p.kind}`;
                panel.style.left = `${p.x}px`;
                panel.style.top = `${p.y}px`;
                panel.style.width = `${p.width}px`;
                panel.style.height = `${p.height}px`;

                const hdr = document.createElement('div');
                hdr.className = 'usim-dm-contracts-rail-header';
                const left = document.createElement('div');
                const t = document.createElement('div');
                t.textContent = p.title;
                left.appendChild(t);
                if (p.subtitle) {
                    const sub = document.createElement('div');
                    sub.className = 'usim-dm-contracts-rail-sub';
                    sub.textContent = p.subtitle;
                    left.appendChild(sub);
                }
                const cnt = document.createElement('span');
                cnt.className = 'usim-dm-col-header-count';
                cnt.textContent = `${p.count} item${p.count === 1 ? '' : 's'}`;
                hdr.append(left, cnt);
                panel.appendChild(hdr);
                el.backdropLayer.appendChild(panel);
            });
        } else if (display.contractsRail) {
            const r = display.contractsRail;
            const rail = document.createElement('div');
            rail.className = 'usim-dm-contracts-rail';
            rail.style.left = `${r.x}px`;
            rail.style.top = `${r.y}px`;
            rail.style.width = `${r.width}px`;
            rail.style.height = `${r.height}px`;
            const hdr = document.createElement('div');
            hdr.className = 'usim-dm-contracts-rail-header';
            const t = document.createElement('span');
            t.textContent = r.title;
            const cnt = document.createElement('span');
            cnt.textContent = `${r.count} item${r.count === 1 ? '' : 's'}`;
            hdr.append(t, cnt);
            rail.appendChild(hdr);
            el.backdropLayer.appendChild(rail);
        }
    }

    function renderGraph() {
        const isStructured = state.perspective !== 'free';
        const filtered = filterGraph(state.nodes, state.edges, state.activeLayers, state.search, {
            vendorMode: state.view.vendor_mode,
            showTesting: state.view.show_testing,
        });

        let display;
        if (state.perspective === 'layered') {
            const selectedNodeObj = state.nodes.find((n) => n.id === state.selectedNodeId);
            const hasAuxFilter = state.activeLayers.has('dto') || state.activeLayers.has('enum') || state.activeLayers.has('provider');
            const includeAux = Boolean(
                hasAuxFilter && (
                    state.search.trim().length > 0
                    || (selectedNodeObj && isAuxiliaryType(selectedNodeObj.type))
                ),
            );
            display = computeLayeredMatrixLayout(filtered.nodes, filtered.edges, {
                groupByFolder: state.view.group_by_folder,
                groupState: state.groups,
                collapsedLanes: state.collapsedLanes,
                autoCollapseMin: 3,
                includeAuxiliaryLayers: includeAux,
                vendorMode: state.view.vendor_mode,
                showTesting: state.view.show_testing,
                allNodes: state.nodes,
                allEdges: state.edges,
            });
        } else if (state.perspective === 'flow') {
            display = computeUserFlowLayout(filtered.nodes, filtered.edges);
        } else if (state.perspective === 'slice') {
            ensureValidSliceTarget();
            display = computeVerticalSliceLayout(state.nodes, state.edges, state.sliceTarget, {
                vendorMode: state.view.vendor_mode,
                showTesting: state.view.show_testing,
            });
        } else if (state.perspective === 'classes') {
            display = computeClassDiagramLayout(state.nodes, state.edges, state.models, {
                search: state.search,
                vendorMode: state.view.vendor_mode,
                showTesting: state.view.show_testing,
            });
        } else if (state.perspective === 'data_model') {
            display = computeDataModelLayout(state.dataModel, {
                search: state.search,
                vendorMode: state.view.vendor_mode,
                showSystemTables: state.showSystemTables,
            });
        } else {
            const freeDisplay = buildDisplayGraph(filtered.nodes, filtered.edges, {
                groupByFolder: state.view.group_by_folder,
                groupState: state.groups,
                autoCollapseMin: 2,
            });
            const contracts = computeContractsMetadata(state.nodes, state.edges, {
                vendorMode: state.view.vendor_mode,
                showTesting: state.view.show_testing,
            });
            const skipIds = new Set();
            const nMap = new Map(freeDisplay.displayNodes.map((n) => [n.id, n]));
            freeDisplay.displayEdges.forEach((e) => {
                if (isLayerSkipEdge(nMap.get(e.from), nMap.get(e.to), e)) skipIds.add(e.id);
            });
            display = { ...freeDisplay, lanes: [], columns: [], contractsRail: null, contractsPanels: [], contracts, layerSkipEdgeIds: skipIds };
        }
        state.lastDisplay = display;

        renderBackdrop(display);
        renderSliceBanner(display);
        renderArchBar(display);

        const nodeMap = new Map(display.displayNodes.map((n) => [n.id, n]));
        const focus = computeFocusSet(
            state.selectedNodeId,
            state.selectedGroupId,
            display.displayNodes,
            display.displayEdges,
            display.groups,
            { transitive: isStructured },
        );
        const spotlightActive = Boolean(state.view.spotlight && focus.active);
        el.world.classList.toggle('is-spotlight-mode', spotlightActive);
        el.world.classList.toggle('is-perspective-slice', state.perspective === 'slice');
        el.world.classList.toggle('is-show-dto-links', Boolean(state.showSliceDtoLinks));
        el.world.classList.remove('is-hover-spotlight');
        el.world.classList.toggle('is-skip-spotlight', Boolean(state.highlightLayerSkips && display.layerSkipEdgeIds?.size > 0));

        // Expanded UML Package Frames
        el.groupsLayer.innerHTML = '';
        display.groups.forEach((group) => {
            if (group.collapsed) return;
            const frame = document.createElement('div');
            frame.className = `usim-dm-group-frame is-type-${group.type}`;
            if (group.origin === 'vendor') frame.classList.add('is-vendor');
            if (state.selectedGroupId === group.id) frame.classList.add('is-selected');
            if (focus.groupIds.has(group.id)) frame.classList.add('is-focused');
            frame.dataset.groupId = group.id;
            frame.style.left = `${group.x}px`;
            frame.style.top = `${group.y}px`;
            frame.style.width = `${group.width}px`;
            frame.style.height = `${group.height}px`;

            const tab = document.createElement('div');
            tab.className = 'usim-dm-group-tab';
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'usim-dm-pkg-toggle';
            toggle.title = 'Collapse package';
            toggle.textContent = '▾';
            toggle.addEventListener('pointerdown', (ev) => ev.stopPropagation());
            toggle.addEventListener('click', (ev) => {
                ev.stopPropagation();
                toggleGroupCollapse(group.id, true);
            });

            const nameSpan = document.createElement('span');
            nameSpan.textContent = `📁 ${group.folder}`;
            const countSpan = document.createElement('span');
            countSpan.className = 'usim-dm-group-count';
            countSpan.textContent = `(${group.memberIds.length})`;

            tab.append(toggle, nameSpan, countSpan);
            if (group.origin === 'vendor') {
                const pill = document.createElement('span');
                pill.className = 'usim-dm-pill is-vendor-pill';
                pill.textContent = '«vendor»';
                tab.appendChild(pill);
            }

            if (isStructured) {
                tab.style.cursor = 'pointer';
                tab.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    if (suppressNextClick) return;
                    state.selectedGroupId = group.id;
                    state.selectedNodeId = null;
                    state.selectedEdgeId = null;
                    renderGraph();
                    renderInspector();
                });
                tab.addEventListener('dblclick', (ev) => {
                    ev.stopPropagation();
                    toggleGroupCollapse(group.id, true);
                });
            } else {
                wireExpandedGroupDrag(tab, frame, group);
            }
            frame.appendChild(tab);
            el.groupsLayer.appendChild(frame);
        });

        const portAssignments = !isStructured
            ? assignEdgePorts(display.displayNodes, display.displayEdges, state.edgePorts)
            : new Map();
        display.portAssignments = portAssignments;
        const usedPortsByNode = new Map();
        portAssignments.forEach((rec, _eid) => {
            const edge = display.displayEdges.find((e) => e.id === _eid);
            if (!edge) return;
            if (rec.sourcePort) {
                if (!usedPortsByNode.has(edge.from)) usedPortsByNode.set(edge.from, new Set());
                usedPortsByNode.get(edge.from).add(rec.sourcePort);
            }
            if (rec.targetPort) {
                if (!usedPortsByNode.has(edge.to)) usedPortsByNode.set(edge.to, new Set());
                usedPortsByNode.get(edge.to).add(rec.targetPort);
            }
        });

        // Edges
        Array.from(el.edgesSvg.querySelectorAll('.usim-dm-edge-group')).forEach((g) => g.remove());
        display.displayEdges.forEach((edge) => {
            const fromNode = nodeMap.get(edge.from);
            const toNode = nodeMap.get(edge.to);
            if (!fromNode || !toNode) return;

            const g = document.createElementNS(SVG_NS, 'g');
            g.setAttribute('class', 'usim-dm-edge-group');
            g.dataset.edgeId = edge.id;
            if (edge.manual) g.classList.add('is-manual');
            if (edge.involvesVendor) g.classList.add('is-vendor-edge');
            if (edge.bundled) g.classList.add('is-bundled');
            if (edge.isLayerSkip) g.classList.add('is-layer-skip');
            if (edge.isModalEdge || edge.kind === 'modal') g.classList.add('is-modal-edge');
            if (edge.isAuxiliaryEdge) g.classList.add('is-auxiliary-edge');
            if (edge.isDtoEdge) g.classList.add('is-dto-edge');
            if (edge.isEnumEdge) g.classList.add('is-enum-edge');
            if (edge.isProviderEdge) g.classList.add('is-provider-edge');
            if (edge.isUmlExtends) g.classList.add('is-uml-extends');
            if (edge.isUmlImplements) g.classList.add('is-uml-implements');
            if (edge.isUmlDependency) g.classList.add('is-uml-dependency');
            if (edge.isErdEdge) g.classList.add('is-erd-edge');
            if (edge.isErdManyToMany) g.classList.add('is-erd-mn-edge');
            if (state.perspective === 'layered') {
                if (edge.crossLane || edge.sameColumn) {
                    g.classList.add('is-ambient');
                } else {
                    g.classList.add('is-intra-lane');
                }
            }
            if (state.selectedEdgeId === edge.id) g.classList.add('is-selected');
            if (focus.edgeIds.has(edge.id)) {
                g.classList.add('is-highlighted', 'is-focused');
                if (focus.upstreamEdgeIds?.has(edge.id)) g.classList.add('is-upstream');
                if (focus.downstreamEdgeIds?.has(edge.id)) g.classList.add('is-downstream');
            }

            const { d, mx, my } = isStructured
                ? computeOrthogonalEdgePath(fromNode, toNode, {
                    channelOffset: edge.channelOffset || 0,
                    bypassY: edge.bypassY,
                    gutterOffset: edge.gutterOffset || 0,
                    auxLaneY: edge.auxLaneY,
                })
                : computeEdgePath(fromNode, toNode, portAssignments.get(edge.id));
            const hit = document.createElementNS(SVG_NS, 'path');
            hit.setAttribute('class', 'usim-dm-edge-hit');
            hit.setAttribute('d', d);

            const path = document.createElementNS(SVG_NS, 'path');
            path.setAttribute('class', 'usim-dm-edge-path');
            path.setAttribute('d', d);

            const dtoSuffix = Array.isArray(edge.sharedDtos) && edge.sharedDtos.length > 0 && state.perspective !== 'free'
                ? ` [${edge.sharedDtos.slice(0, 1).join('')}${edge.sharedDtos.length > 1 ? ` +${edge.sharedDtos.length - 1}` : ''}]`
                : '';
            const label = (edge.label || '') + dtoSuffix;
            g.append(hit, path);

            if (label) {
                const bgW = Math.max(40, label.length * 6.4 + 12);
                const rect = document.createElementNS(SVG_NS, 'rect');
                rect.setAttribute('class', 'usim-dm-edge-label-bg');
                rect.setAttribute('x', String(mx - bgW / 2));
                rect.setAttribute('y', String(my - 9));
                rect.setAttribute('width', String(bgW));
                rect.setAttribute('height', '18');
                rect.setAttribute('rx', '9');

                const text = document.createElementNS(SVG_NS, 'text');
                text.setAttribute('class', 'usim-dm-edge-label-text');
                text.setAttribute('x', String(mx));
                text.setAttribute('y', String(my + 3.5));
                text.setAttribute('text-anchor', 'middle');
                text.textContent = label;
                g.append(rect, text);
            }

            g.addEventListener('click', (ev) => {
                ev.stopPropagation();
                if (suppressNextClick) return;
                state.selectedEdgeId = edge.id;
                state.selectedNodeId = null;
                state.selectedGroupId = null;
                renderGraph();
                renderInspector();
            });

            el.edgesSvg.appendChild(g);
        });

        // Nodes & Collapsed Package Cards
        el.nodesLayer.innerHTML = '';
        display.displayNodes.forEach((node) => {
            const card = document.createElement('div');
            card.className = `usim-dm-node is-type-${node.type}`;
            if (isVendorNode(node)) card.classList.add('is-vendor');
            if (node.isGroup && node.collapsed) card.classList.add('is-group-collapsed');
            if (node.meta?.ephemeral) card.classList.add('is-ephemeral');
            if (node.meta?.offline) card.classList.add('is-offline');
            if (state.selectedNodeId === node.id || (node.isGroup && state.selectedGroupId === node.id)) {
                card.classList.add('is-selected');
            }
            if (focus.nodeIds.has(node.id)) card.classList.add('is-focused');
            card.dataset.nodeId = node.id;
            card.style.left = `${node.x}px`;
            card.style.top = `${node.y}px`;

            if (node.isGroup && node.collapsed) {
                const pkgTab = document.createElement('div');
                pkgTab.className = 'usim-dm-node-pkg-tab';
                pkgTab.textContent = `📁 ${node.type}`;

                const head = document.createElement('div');
                head.className = 'usim-dm-node-head';
                const left = document.createElement('span');
                left.className = 'usim-dm-node-type';
                left.textContent = 'package';
                head.appendChild(left);

                const right = document.createElement('span');
                right.style.display = 'inline-flex';
                right.style.alignItems = 'center';
                right.style.gap = '4px';
                if (isVendorNode(node)) {
                    const vp = document.createElement('span');
                    vp.className = 'usim-dm-pill is-vendor-pill';
                    vp.textContent = '«vendor»';
                    right.appendChild(vp);
                }
                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'usim-dm-pkg-toggle';
                toggleBtn.title = 'Expand package';
                toggleBtn.textContent = '▸';
                toggleBtn.addEventListener('pointerdown', (ev) => ev.stopPropagation());
                toggleBtn.addEventListener('click', (ev) => {
                    ev.stopPropagation();
                    toggleGroupCollapse(node.id, false);
                });
                right.appendChild(toggleBtn);
                head.appendChild(right);

                const title = document.createElement('div');
                title.className = 'usim-dm-node-title';
                title.textContent = node.label;

                const sub = document.createElement('div');
                sub.className = 'usim-dm-node-sub';
                sub.textContent = node.subtitle || '';

                card.append(pkgTab, head, title, sub);
                if (isStructured) {
                    card.addEventListener('click', (ev) => {
                        ev.stopPropagation();
                        if (suppressNextClick) return;
                        state.selectedGroupId = node.id;
                        state.selectedNodeId = null;
                        state.selectedEdgeId = null;
                        renderGraph();
                        renderInspector();
                    });
                    card.addEventListener('dblclick', (ev) => {
                        ev.stopPropagation();
                        toggleGroupCollapse(node.id, false);
                    });
                    card.addEventListener('pointerenter', () => applyHoverSpotlight(node.id));
                    card.addEventListener('pointerleave', () => applyHoverSpotlight(null));
                } else {
                    wireCollapsedGroupEvents(card, node);
                }
            } else {
                const pills = [];
                if (isVendorNode(node)) pills.push('<span class="usim-dm-pill is-vendor-pill">«vendor»</span>');
                if (node.meta?.offline) pills.push('<span class="usim-dm-pill">offline</span>');
                else if (node.meta?.ephemeral) pills.push('<span class="usim-dm-pill">ephemeral</span>');
                else if (node.meta?.overridden_by) pills.push('<span class="usim-dm-pill">overridden</span>');

                card.innerHTML = `
                    <div class="usim-dm-node-head">
                        <span class="usim-dm-node-type">${node.type}</span>
                        <span style="display:inline-flex;gap:4px">${pills.join('')}</span>
                    </div>
                    <div class="usim-dm-node-title"></div>
                    <div class="usim-dm-node-sub"></div>
                `;
                card.querySelector('.usim-dm-node-title').textContent = node.label;
                card.querySelector('.usim-dm-node-sub').textContent = node.subtitle || '';

                if (node.isUmlClassCard) {
                    card.style.width = `${node.width}px`;
                    card.style.minHeight = `${node.height}px`;
                    card.classList.add('is-uml-class-card');
                    card.innerHTML = '';

                    const header = document.createElement('div');
                    header.className = 'usim-dm-uml-header';
                    const stereo = document.createElement('div');
                    stereo.className = 'usim-dm-uml-stereo';
                    stereo.textContent = node.umlStereotype || `«${node.type}»`;
                    const titleEl = document.createElement('div');
                    titleEl.className = 'usim-dm-uml-name';
                    titleEl.textContent = node.label;
                    header.append(stereo, titleEl);
                    if (node.umlExtends) {
                        const ext = document.createElement('div');
                        ext.className = 'usim-dm-uml-extends';
                        ext.textContent = `extends ${node.umlExtends}`;
                        header.appendChild(ext);
                    }
                    card.appendChild(header);

                    const attrBox = document.createElement('div');
                    attrBox.className = 'usim-dm-uml-section';
                    const attrs = Array.isArray(node.umlAttrs) ? node.umlAttrs : [];
                    if (attrs.length === 0) {
                        const emptyA = document.createElement('div');
                        emptyA.className = 'usim-dm-uml-empty';
                        emptyA.textContent = '—';
                        attrBox.appendChild(emptyA);
                    } else {
                        attrs.slice(0, 6).forEach((lineTxt) => {
                            const rowEl = document.createElement('div');
                            rowEl.className = 'usim-dm-uml-member';
                            rowEl.textContent = lineTxt;
                            rowEl.title = lineTxt;
                            attrBox.appendChild(rowEl);
                        });
                        if (attrs.length > 6) {
                            const moreA = document.createElement('div');
                            moreA.className = 'usim-dm-uml-more';
                            moreA.textContent = `+${attrs.length - 6} more attributes`;
                            attrBox.appendChild(moreA);
                        }
                    }
                    card.appendChild(attrBox);

                    const methBox = document.createElement('div');
                    methBox.className = 'usim-dm-uml-section';
                    const methods = Array.isArray(node.umlMethods) ? node.umlMethods : [];
                    if (methods.length === 0) {
                        const emptyM = document.createElement('div');
                        emptyM.className = 'usim-dm-uml-empty';
                        emptyM.textContent = '—';
                        methBox.appendChild(emptyM);
                    } else {
                        methods.slice(0, 6).forEach((lineTxt) => {
                            const rowEl = document.createElement('div');
                            rowEl.className = 'usim-dm-uml-member';
                            rowEl.textContent = lineTxt;
                            rowEl.title = lineTxt;
                            methBox.appendChild(rowEl);
                        });
                        if (methods.length > 6) {
                            const moreM = document.createElement('div');
                            moreM.className = 'usim-dm-uml-more';
                            moreM.textContent = `+${methods.length - 6} more methods`;
                            methBox.appendChild(moreM);
                        }
                    }
                    card.appendChild(methBox);
                } else if (node.isErdTableCard) {
                    const tbl = node.erdTable || node.meta || {};
                    card.style.width = `${node.width}px`;
                    card.style.minHeight = `${node.height}px`;
                    card.classList.add('is-erd-table-card');
                    if (tbl.is_pivot) card.classList.add('is-erd-pivot');
                    if (tbl.migrated === false) card.classList.add('is-erd-unmigrated');
                    if (tbl.is_system) card.classList.add('is-erd-system');
                    card.innerHTML = '';

                    const header = document.createElement('div');
                    header.className = 'usim-dm-erd-header';
                    const nameWrap = document.createElement('div');
                    nameWrap.className = 'usim-dm-erd-title';
                    nameWrap.textContent = `🗄 ${node.label}`;
                    const badges = document.createElement('div');
                    badges.className = 'usim-dm-erd-badges';
                    if (tbl.model_name) {
                        const mp = document.createElement('span');
                        mp.className = 'usim-dm-erd-badge is-model';
                        mp.textContent = tbl.model_name;
                        badges.appendChild(mp);
                    }
                    if (tbl.is_pivot) {
                        const pp = document.createElement('span');
                        pp.className = 'usim-dm-erd-badge is-pivot';
                        pp.textContent = 'pivot';
                        badges.appendChild(pp);
                    }
                    if (tbl.migrated === false) {
                        const up = document.createElement('span');
                        up.className = 'usim-dm-erd-badge is-warn';
                        up.textContent = 'unmigrated';
                        badges.appendChild(up);
                    }
                    header.append(nameWrap, badges);
                    card.appendChild(header);

                    const colsBox = document.createElement('div');
                    colsBox.className = 'usim-dm-erd-cols';
                    const cols = Array.isArray(tbl.columns) ? tbl.columns : [];
                    cols.slice(0, 12).forEach((col) => {
                        const row = document.createElement('div');
                        row.className = 'usim-dm-erd-col-row';
                        if (col.pk) row.classList.add('is-pk');
                        if (col.fk) row.classList.add('is-fk');

                        const left = document.createElement('span');
                        left.className = 'usim-dm-erd-col-left';
                        if (col.pk) {
                            const b = document.createElement('span');
                            b.className = 'usim-dm-erd-key is-pk';
                            b.textContent = 'PK';
                            left.appendChild(b);
                        } else if (col.fk) {
                            const b = document.createElement('span');
                            b.className = 'usim-dm-erd-key is-fk';
                            b.textContent = 'FK';
                            left.appendChild(b);
                        } else if (col.unique) {
                            const b = document.createElement('span');
                            b.className = 'usim-dm-erd-key is-uq';
                            b.textContent = 'UQ';
                            left.appendChild(b);
                        } else if (col.index) {
                            const b = document.createElement('span');
                            b.className = 'usim-dm-erd-key is-idx';
                            b.textContent = 'IX';
                            left.appendChild(b);
                        }
                        const colName = document.createElement('span');
                        colName.className = 'usim-dm-erd-col-name';
                        colName.textContent = col.name;
                        left.appendChild(colName);

                        const typeSpan = document.createElement('span');
                        typeSpan.className = 'usim-dm-erd-col-type';
                        typeSpan.textContent = `${col.type}${col.nullable ? '?' : ''}`;
                        row.append(left, typeSpan);
                        colsBox.appendChild(row);
                    });
                    if (cols.length > 12) {
                        const moreC = document.createElement('div');
                        moreC.className = 'usim-dm-uml-more';
                        moreC.textContent = `+${cols.length - 12} more columns`;
                        colsBox.appendChild(moreC);
                    }
                    card.appendChild(colsBox);
                } else if (node.isSliceAuxCard && node.type === 'dto') {
                    card.style.width = `${node.width}px`;
                    card.style.height = `${node.height}px`;
                    card.classList.add('is-slice-aux-card', 'is-slice-dto-card');
                    const fields = Array.isArray(node.sliceFields) ? node.sliceFields : [];
                    if (fields.length > 0) {
                        const list = document.createElement('div');
                        list.className = 'usim-dm-slice-aux-list';
                        fields.slice(0, 4).forEach((f) => {
                            const line = document.createElement('div');
                            line.className = 'usim-dm-slice-aux-item';
                            line.textContent = f;
                            list.appendChild(line);
                        });
                        if (fields.length > 4) {
                            const more = document.createElement('div');
                            more.className = 'usim-dm-slice-aux-more';
                            more.textContent = `+${fields.length - 4} more`;
                            list.appendChild(more);
                        }
                        card.appendChild(list);
                    }
                    if (Array.isArray(node.sliceUsers) && node.sliceUsers.length > 0) {
                        const footer = document.createElement('div');
                        footer.className = 'usim-dm-slice-aux-footer';
                        footer.textContent = `Used by: ${node.sliceUsers.join(' · ')}`;
                        card.appendChild(footer);
                    }
                } else if (node.isSliceAuxCard && node.type === 'enum') {
                    card.style.width = `${node.width}px`;
                    card.style.height = `${node.height}px`;
                    card.classList.add('is-slice-aux-card', 'is-slice-enum-card');
                    const cases = Array.isArray(node.sliceCases) ? node.sliceCases : [];
                    if (cases.length > 0) {
                        const list = document.createElement('div');
                        list.className = 'usim-dm-slice-aux-list';
                        cases.slice(0, 4).forEach((c) => {
                            const line = document.createElement('div');
                            line.className = 'usim-dm-slice-aux-item';
                            line.textContent = c;
                            list.appendChild(line);
                        });
                        if (cases.length > 4) {
                            const more = document.createElement('div');
                            more.className = 'usim-dm-slice-aux-more';
                            more.textContent = `+${cases.length - 4} more`;
                            list.appendChild(more);
                        }
                        card.appendChild(list);
                    }
                    if (Array.isArray(node.sliceUsers) && node.sliceUsers.length > 0) {
                        const footer = document.createElement('div');
                        footer.className = 'usim-dm-slice-aux-footer';
                        footer.textContent = `Used by: ${node.sliceUsers.join(' · ')}`;
                        card.appendChild(footer);
                    }
                } else if (node.isSliceAuxCard && node.type === 'provider') {
                    card.style.width = `${node.width}px`;
                    card.style.height = `${node.height}px`;
                    card.classList.add('is-slice-aux-card', 'is-slice-provider-card');
                    const bindings = Array.isArray(node.sliceBindings) ? node.sliceBindings : [];
                    if (bindings.length > 0) {
                        const list = document.createElement('div');
                        list.className = 'usim-dm-slice-aux-list';
                        bindings.slice(0, 4).forEach((b) => {
                            const line = document.createElement('div');
                            line.className = 'usim-dm-slice-aux-item';
                            line.textContent = b.label;
                            list.appendChild(line);
                        });
                        if (bindings.length > 4) {
                            const more = document.createElement('div');
                            more.className = 'usim-dm-slice-aux-more';
                            more.textContent = `+${bindings.length - 4} more`;
                            list.appendChild(more);
                        }
                        card.appendChild(list);
                    }
                }

                const cInfo = node.contracts || display.contracts?.nodeContracts?.get(node.id);
                const cEnums = Array.isArray(cInfo?.enums) ? cInfo.enums : [];
                if (state.perspective !== 'free' && cInfo && (cInfo.dtos.length > 0 || cEnums.length > 0 || cInfo.providers.length > 0)) {
                    const row = document.createElement('div');
                    row.className = 'usim-dm-node-contracts';
                    if (cInfo.dtos.length > 0) {
                        const p = document.createElement('span');
                        p.className = 'usim-dm-contract-pill is-dto';
                        p.textContent = `📦 ${cInfo.dtos.length} DTO${cInfo.dtos.length === 1 ? '' : 's'}`;
                        p.title = cInfo.dtos.map((d) => d.label).join(', ');
                        if (state.perspective === 'slice') {
                            p.style.cursor = 'pointer';
                            const dtoIds = cInfo.dtos.map((d) => d.id);
                            p.addEventListener('pointerenter', (ev) => {
                                ev.stopPropagation();
                                applyAuxLinkHighlight(dtoIds);
                            });
                            p.addEventListener('pointerleave', (ev) => {
                                ev.stopPropagation();
                                clearAuxiliaryHighlights();
                            });
                            p.addEventListener('click', (ev) => {
                                ev.stopPropagation();
                                state.selectedNodeId = dtoIds[0];
                                state.selectedGroupId = null;
                                state.selectedEdgeId = null;
                                renderGraph();
                                renderInspector();
                            });
                        }
                        row.appendChild(p);
                    }
                    if (cEnums.length > 0) {
                        const p = document.createElement('span');
                        p.className = 'usim-dm-contract-pill is-enum';
                        p.textContent = `🏷 ${cEnums.length} Enum${cEnums.length === 1 ? '' : 's'}`;
                        p.title = cEnums.map((en) => en.label).join(', ');
                        if (state.perspective === 'slice') {
                            p.style.cursor = 'pointer';
                            const enumIds = cEnums.map((en) => en.id);
                            p.addEventListener('pointerenter', (ev) => {
                                ev.stopPropagation();
                                applyAuxLinkHighlight(enumIds);
                            });
                            p.addEventListener('pointerleave', (ev) => {
                                ev.stopPropagation();
                                clearAuxiliaryHighlights();
                            });
                            p.addEventListener('click', (ev) => {
                                ev.stopPropagation();
                                state.selectedNodeId = enumIds[0];
                                state.selectedGroupId = null;
                                state.selectedEdgeId = null;
                                renderGraph();
                                renderInspector();
                            });
                        }
                        row.appendChild(p);
                    }
                    if (cInfo.providers.length > 0) {
                        const p = document.createElement('span');
                        p.className = 'usim-dm-contract-pill is-provider';
                        p.textContent = `🔌 ${cInfo.providers.length} DI`;
                        p.title = cInfo.providers.map((pr) => pr.label).join(', ');
                        if (state.perspective === 'slice') {
                            p.style.cursor = 'pointer';
                            const provIds = cInfo.providers.map((pr) => pr.id);
                            p.addEventListener('pointerenter', (ev) => {
                                ev.stopPropagation();
                                applyAuxLinkHighlight(provIds);
                            });
                            p.addEventListener('pointerleave', (ev) => {
                                ev.stopPropagation();
                                clearAuxiliaryHighlights();
                            });
                            p.addEventListener('click', (ev) => {
                                ev.stopPropagation();
                                state.selectedNodeId = provIds[0];
                                state.selectedGroupId = null;
                                state.selectedEdgeId = null;
                                renderGraph();
                                renderInspector();
                            });
                        }
                        row.appendChild(p);
                    }
                    card.appendChild(row);
                }

                card.addEventListener('pointerenter', () => applyHoverSpotlight(node.id));
                card.addEventListener('pointerleave', () => applyHoverSpotlight(null));

                if (isStructured) {
                    card.addEventListener('click', (ev) => {
                        ev.stopPropagation();
                        if (suppressNextClick) return;
                        if (state.tool === 'connect') {
                            handleConnectClick(node);
                            return;
                        }
                        state.selectedNodeId = node.id;
                        state.selectedGroupId = null;
                        state.selectedEdgeId = null;
                        renderGraph();
                        renderInspector();
                    });
                    card.addEventListener('dblclick', (ev) => {
                        ev.stopPropagation();
                        if (node.type === 'screen' && node.meta?.has_layout && node.meta?.editable !== false && !isVendorNode(node)) {
                            openScreenDesigner(node);
                        } else if (node.file) {
                            openCode({ file: node.file, line: node.line || 1 });
                        }
                    });
                } else {
                    wireNodeEvents(card, node);
                }
            }

            if (!isStructured) {
                appendNodePorts(card, node, usedPortsByNode.get(node.id));
            }
            el.nodesLayer.appendChild(card);
        });
    }

    function appendNodePorts(card, node, usedPorts) {
        NODE_PORTS.forEach((p) => {
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'usim-dm-node-port';
            if (usedPorts && usedPorts.has(p.id)) {
                dot.classList.add('is-connected');
            }
            dot.dataset.port = p.id;
            dot.title = `Port ${p.id}`;
            dot.style.left = `${Math.round(p.fx * 100)}%`;
            dot.style.top = `${Math.round(p.fy * 100)}%`;
            dot.addEventListener('pointerdown', (ev) => {
                ev.stopPropagation();
            });
            dot.addEventListener('click', (ev) => {
                ev.stopPropagation();
                if (state.tool !== 'connect') {
                    setTool('connect');
                }
                handleConnectClick(node, p.id);
            });
            card.appendChild(dot);
        });
    }

    function wireExpandedGroupDrag(tab, frame, group) {
        let drag = null;
        tab.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || e.target.closest('button')) return;
            e.stopPropagation();
            tab.setPointerCapture(e.pointerId);
            const memberSnapshots = state.nodes
                .filter((n) => group.memberIds.includes(n.id))
                .map((n) => ({ node: n, origX: n.x, origY: n.y }));
            drag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                origX: group.x,
                origY: group.y,
                memberSnapshots,
                moved: false,
            };
        });

        tab.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            const dx = (e.clientX - drag.startX) / state.viewport.zoom;
            const dy = (e.clientY - drag.startY) / state.viewport.zoom;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) drag.moved = true;
            if (!drag.moved) return;

            const useSnap = state.snapToGrid && !e.altKey;
            if (drag.memberSnapshots.length > 0) {
                const first = drag.memberSnapshots[0];
                const nextFirstX = useSnap ? snapToGrid(first.origX + dx) : Math.round(first.origX + dx);
                const nextFirstY = useSnap ? snapToGrid(first.origY + dy) : Math.round(first.origY + dy);
                const effDx = nextFirstX - first.origX;
                const effDy = nextFirstY - first.origY;
                frame.style.left = `${Math.round(drag.origX + effDx)}px`;
                frame.style.top = `${Math.round(drag.origY + effDy)}px`;
                drag.memberSnapshots.forEach((snap) => {
                    snap.node.x = Math.round(snap.origX + effDx);
                    snap.node.y = Math.round(snap.origY + effDy);
                    syncManualStorePosition(snap.node);
                    const card = el.nodesLayer.querySelector(`[data-node-id="${CSS.escape(snap.node.id)}"]`);
                    if (card) {
                        card.style.left = `${snap.node.x}px`;
                        card.style.top = `${snap.node.y}px`;
                    }
                });
            } else {
                const nextX = useSnap ? snapToGrid(drag.origX + dx) : Math.round(drag.origX + dx);
                const nextY = useSnap ? snapToGrid(drag.origY + dy) : Math.round(drag.origY + dy);
                frame.style.left = `${nextX}px`;
                frame.style.top = `${nextY}px`;
            }
            updateEdgesForDisplayIds(new Set(group.memberIds));
        });

        const end = (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            try { tab.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            const wasMoved = drag.moved;
            drag = null;
            if (wasMoved) {
                markDirty();
                renderGraph();
            } else {
                state.selectedGroupId = group.id;
                state.selectedNodeId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
        };
        tab.addEventListener('pointerup', end);
        tab.addEventListener('pointercancel', end);
        tab.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            toggleGroupCollapse(group.id, true);
        });
    }

    function wireCollapsedGroupEvents(card, pkgNode) {
        let drag = null;
        card.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || e.target.closest('button')) return;
            e.stopPropagation();
            card.setPointerCapture(e.pointerId);
            drag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                origX: pkgNode.x,
                origY: pkgNode.y,
                moved: false,
            };
        });

        card.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            const dx = (e.clientX - drag.startX) / state.viewport.zoom;
            const dy = (e.clientY - drag.startY) / state.viewport.zoom;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) drag.moved = true;
            if (!drag.moved) return;

            const useSnap = state.snapToGrid && !e.altKey;
            pkgNode.x = useSnap ? snapToGrid(drag.origX + dx) : Math.round(drag.origX + dx);
            pkgNode.y = useSnap ? snapToGrid(drag.origY + dy) : Math.round(drag.origY + dy);
            card.style.left = `${pkgNode.x}px`;
            card.style.top = `${pkgNode.y}px`;
            updateEdgesForDisplayIds(new Set([pkgNode.id]));
        });

        const end = (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            try { card.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            const wasMoved = drag.moved;
            drag = null;
            if (wasMoved) {
                state.groups[pkgNode.id] = {
                    ...(state.groups[pkgNode.id] || {}),
                    collapsed: true,
                    x: pkgNode.x,
                    y: pkgNode.y,
                };
                markDirty();
            } else {
                state.selectedGroupId = pkgNode.id;
                state.selectedNodeId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
        };
        card.addEventListener('pointerup', end);
        card.addEventListener('pointercancel', end);
        card.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            toggleGroupCollapse(pkgNode.id, false);
        });
    }

    function wireNodeEvents(card, node) {
        let drag = null;
        card.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            e.stopPropagation();

            if (state.tool === 'connect') {
                handleConnectClick(node);
                return;
            }

            card.setPointerCapture(e.pointerId);
            drag = {
                pointerId: e.pointerId,
                startX: e.clientX,
                startY: e.clientY,
                origX: node.x,
                origY: node.y,
                moved: false,
            };
        });

        card.addEventListener('pointermove', (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            const dx = (e.clientX - drag.startX) / state.viewport.zoom;
            const dy = (e.clientY - drag.startY) / state.viewport.zoom;
            if (Math.abs(dx) > 3 || Math.abs(dy) > 3) {
                drag.moved = true;
            }
            if (drag.moved) {
                const useSnap = state.snapToGrid && !e.altKey;
                const origNode = state.nodes.find((n) => n.id === node.id);
                node.x = useSnap ? snapToGrid(drag.origX + dx) : Math.round(drag.origX + dx);
                node.y = useSnap ? snapToGrid(drag.origY + dy) : Math.round(drag.origY + dy);
                if (origNode) {
                    origNode.x = node.x;
                    origNode.y = node.y;
                    syncManualStorePosition(origNode);
                }
                card.style.left = `${node.x}px`;
                card.style.top = `${node.y}px`;
                updateEdgesForDisplayIds(new Set([node.id]));
            }
        });

        const endDrag = (e) => {
            if (!drag || e.pointerId !== drag.pointerId) return;
            try { card.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            const wasMoved = drag.moved;
            drag = null;
            if (wasMoved) {
                markDirty();
                if (node.group_id) renderGraph();
            } else {
                state.selectedNodeId = node.id;
                state.selectedGroupId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
        };
        card.addEventListener('pointerup', endDrag);
        card.addEventListener('pointercancel', endDrag);

        card.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            if (node.type === 'screen' && node.meta?.has_layout && node.meta?.editable !== false && !isVendorNode(node)) {
                openScreenDesigner(node);
            } else if (node.file) {
                openCode({ file: node.file, line: node.line || 1 });
            }
        });
    }

    function updateEdgesForDisplayIds(touchedIds) {
        const displayMap = new Map(state.lastDisplay.displayNodes.map((n) => [n.id, n]));
        state.nodes.forEach((n) => {
            if (displayMap.has(n.id)) {
                const d = displayMap.get(n.id);
                d.x = n.x;
                d.y = n.y;
            }
        });
        const prevAssignments = state.lastDisplay.portAssignments || new Map();
        const portAssignments = assignEdgePorts(state.lastDisplay.displayNodes, state.lastDisplay.displayEdges, state.edgePorts);
        state.lastDisplay.portAssignments = portAssignments;

        el.edgesSvg.querySelectorAll('.usim-dm-edge-group').forEach((g) => {
            const edge = state.lastDisplay.displayEdges.find((e) => e.id === g.dataset.edgeId);
            if (!edge) return;
            const nextPort = portAssignments.get(edge.id);
            const prevPort = prevAssignments.get(edge.id);
            const portChanged = prevPort && nextPort && (
                prevPort.sourcePort !== nextPort.sourcePort || prevPort.targetPort !== nextPort.targetPort
            );
            if (!touchedIds.has(edge.from) && !touchedIds.has(edge.to) && !portChanged) return;
            const fromNode = displayMap.get(edge.from);
            const toNode = displayMap.get(edge.to);
            if (!fromNode || !toNode) return;
            const { d, mx, my } = computeEdgePath(fromNode, toNode, nextPort);
            const hit = g.querySelector('.usim-dm-edge-hit');
            const path = g.querySelector('.usim-dm-edge-path');
            if (hit) hit.setAttribute('d', d);
            if (path) path.setAttribute('d', d);
            const rect = g.querySelector('.usim-dm-edge-label-bg');
            const text = g.querySelector('.usim-dm-edge-label-text');
            if (rect && text) {
                const bgW = Number(rect.getAttribute('width')) || 40;
                rect.setAttribute('x', String(mx - bgW / 2));
                rect.setAttribute('y', String(my - 9));
                text.setAttribute('x', String(mx));
                text.setAttribute('y', String(my + 3.5));
            }
        });
    }

    function handleConnectClick(node, portId = null) {
        if (!state.connectFromId) {
            state.connectFromId = node.id;
            state.connectFromPort = NODE_PORT_MAP.has(portId) ? portId : null;
            const portHint = state.connectFromPort ? ` [${state.connectFromPort}]` : '';
            el.hintBar.textContent = `Source: ${node.label}${portHint} — click a target node or port to connect (Esc to cancel)`;
            el.hintBar.hidden = false;
            return;
        }
        if (state.connectFromId === node.id) {
            state.connectFromId = null;
            state.connectFromPort = null;
            el.hintBar.hidden = true;
            return;
        }
        const label = globalScope.prompt('Relation label:', 'uses');
        if (label !== null) {
            const edgeId = `manual:${Date.now()}`;
            const cleanLabel = label.trim() || 'uses';
            const manualEdge = {
                id: edgeId,
                from: state.connectFromId,
                to: node.id,
                label: cleanLabel,
                default_label: cleanLabel,
                kind: 'manual',
                manual: true,
            };
            const targetPort = NODE_PORT_MAP.has(portId) ? portId : null;
            if (state.connectFromPort || targetPort) {
                const entry = {};
                if (state.connectFromPort) {
                    entry.source_port = state.connectFromPort;
                    manualEdge.source_port = state.connectFromPort;
                }
                if (targetPort) {
                    entry.target_port = targetPort;
                    manualEdge.target_port = targetPort;
                }
                state.edgePorts[edgeId] = entry;
            }
            state.manualEdges.push({ id: edgeId, from: manualEdge.from, to: manualEdge.to, label: cleanLabel, kind: 'manual' });
            state.edges.push(manualEdge);
            markDirty();
            state.selectedEdgeId = edgeId;
            state.selectedNodeId = null;
            state.selectedGroupId = null;
        }
        state.connectFromId = null;
        state.connectFromPort = null;
        setTool('select');
        renderGraph();
        renderInspector();
    }

    function setTool(tool) {
        state.tool = tool;
        el.toolSelect.classList.toggle('is-active', tool === 'select');
        el.toolConnect.classList.toggle('is-active', tool === 'connect');
        el.stage.classList.toggle('is-connect-mode', tool === 'connect');
        if (tool === 'connect') {
            el.hintBar.textContent = 'Connect mode: click a source node or port';
            el.hintBar.hidden = false;
        } else {
            state.connectFromId = null;
            state.connectFromPort = null;
            el.hintBar.hidden = true;
        }
    }

    async function openCode({ file, method, property, line }) {
        try {
            const payload = { file };
            if (method) payload.method = method;
            if (property) payload.property = property;
            if (line) payload.line = line;
            const data = await apiFetch('/open-code', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            const targetPath = `${data.relative_file}:${data.line}`;
            if (data.opened_via === 'none') {
                navigator.clipboard?.writeText(targetPath).catch(() => {});
                showToast(`Couldn't reach editor — copied ${targetPath}`, 'error');
                return;
            }
            const shouldOpenUrl = data.open_url !== undefined ? data.open_url === true : data.opened_via === 'url';
            if (shouldOpenUrl && data.editor_url) {
                const scheme = parseSafeEditorScheme(data.editor_url) || 'editor';
                launchEditorUrl(data.editor_url);
                showEditorLaunchToast(`Launching ${scheme}:// for ${targetPath}`, data.editor_url, targetPath);
            } else {
                const via = data.opened_via === 'cli' ? ' via editor CLI' : '';
                showToast(`Opened ${targetPath}${via}`, 'success');
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    function openScreenDesigner(node) {
        const screenId = node.meta?.screen_id || node.label;
        el.designerTitle.textContent = `Designing ${screenId}`;
        el.designerLiveLink.href = node.meta?.slug || '/';
        el.designerFrame.src = `${boot.studioUrl}?screen=${encodeURIComponent(screenId)}`;
        el.designerModal.hidden = false;
    }

    function renderInspector() {
        el.inspectorBody.innerHTML = '';

        // Package Inspector
        if (state.selectedGroupId) {
            const group = state.lastDisplay.groups.find((g) => g.id === state.selectedGroupId);
            if (!group) return;
            el.inspectorBadge.textContent = group.origin === 'vendor' ? 'vendor pkg' : 'package';

            const head = document.createElement('div');
            head.className = 'usim-dm-detail-block';
            head.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path"></div>';
            head.querySelector('.usim-dm-detail-title').textContent = `📁 ${group.folder}`;
            head.querySelector('.usim-dm-detail-path').textContent = `${group.origin} · ${group.type} · ${group.memberIds.length} node(s)`;

            const actions = document.createElement('div');
            actions.className = 'usim-dm-actions';
            const toggleBtn = document.createElement('button');
            toggleBtn.type = 'button';
            toggleBtn.className = 'usim-dm-btn is-primary';
            toggleBtn.textContent = group.collapsed ? '▸ Expand Package' : '▾ Collapse Package';
            toggleBtn.addEventListener('click', () => toggleGroupCollapse(group.id, !group.collapsed));
            actions.appendChild(toggleBtn);
            if (group.domain || group.folder) {
                const sliceBtn = document.createElement('button');
                sliceBtn.type = 'button';
                sliceBtn.className = 'usim-dm-btn';
                sliceBtn.textContent = '🔬 Slice';
                sliceBtn.addEventListener('click', () => openVerticalSlice({ kind: 'domain', domain: group.domain || String(group.folder).split('/')[0] }));
                actions.appendChild(sliceBtn);
            }
            head.appendChild(actions);
            el.inspectorBody.appendChild(head);

            const sec = createDetailSection(`Members (${group.members.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            group.members.forEach((m) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = m.label;
                item.lastChild.textContent = m.subtitle || m.relative_file || '';
                item.addEventListener('click', () => {
                    if (group.collapsed) toggleGroupCollapse(group.id, false);
                    state.selectedNodeId = m.id;
                    state.selectedGroupId = null;
                    renderGraph();
                    renderInspector();
                });
                item.addEventListener('dblclick', () => {
                    if (m.type === 'screen' && m.meta?.has_layout && m.meta?.editable !== false && !isVendorNode(m)) {
                        openScreenDesigner(m);
                    } else if (m.file) {
                        openCode({ file: m.file, line: m.line || 1 });
                    }
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
            return;
        }

        // Edge / Bundled Edge Inspector
        if (state.selectedEdgeId) {
            const displayEdge = state.lastDisplay.displayEdges.find((e) => e.id === state.selectedEdgeId)
                || state.edges.find((e) => e.id === state.selectedEdgeId);
            if (!displayEdge) return;

            if (displayEdge.bundled) {
                el.inspectorBadge.textContent = `${displayEdge.count} bundled`;
                const block = document.createElement('div');
                block.className = 'usim-dm-detail-block';
                block.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path">Aggregated relations</div>';
                const fromLbl = state.lastDisplay.displayNodes.find((n) => n.id === displayEdge.from)?.label || displayEdge.from;
                const toLbl = state.lastDisplay.displayNodes.find((n) => n.id === displayEdge.to)?.label || displayEdge.to;
                block.querySelector('.usim-dm-detail-title').textContent = `${fromLbl} → ${toLbl}`;
                el.inspectorBody.appendChild(block);

                const sec = createDetailSection(`Underlying Edges (${displayEdge.underlyingEdges.length})`);
                const list = document.createElement('div');
                list.className = 'usim-dm-list';
                displayEdge.underlyingEdges.forEach((ue) => {
                    const fn = state.nodes.find((n) => n.id === ue.from)?.label || ue.from;
                    const tn = state.nodes.find((n) => n.id === ue.to)?.label || ue.to;
                    const item = document.createElement('div');
                    item.className = 'usim-dm-list-item';
                    item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                    item.firstChild.textContent = `${fn} → ${tn}`;
                    item.lastChild.textContent = `${ue.kind} · ${ue.label}`;
                    list.appendChild(item);
                });
                sec.appendChild(list);
                el.inspectorBody.appendChild(sec);
                return;
            }

            const edge = state.edges.find((e) => e.id === displayEdge.id) || displayEdge;
            const fromNode = state.nodes.find((n) => n.id === edge.from);
            const toNode = state.nodes.find((n) => n.id === edge.to);
            el.inspectorBadge.textContent = edge.manual ? 'manual edge' : 'edge';

            const block = document.createElement('div');
            block.className = 'usim-dm-detail-block';
            block.innerHTML = `<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path">${edge.kind}</div>`;
            block.querySelector('.usim-dm-detail-title').textContent = `${fromNode?.label || edge.from} → ${toNode?.label || edge.to}`;
            if (isLayerSkipEdge(fromNode, toNode, edge)) {
                const warn = document.createElement('div');
                warn.className = 'usim-dm-warn-box';
                warn.textContent = '⚠ Layer skip: Presentation accesses Persistence/DataStore directly without going through a Service.';
                block.appendChild(warn);
            }
            if (Array.isArray(displayEdge.sharedDtos) && displayEdge.sharedDtos.length > 0) {
                const dtoRow = document.createElement('div');
                dtoRow.className = 'usim-dm-node-contracts';
                displayEdge.sharedDtos.forEach((dtoName) => {
                    const pill = document.createElement('span');
                    pill.className = 'usim-dm-contract-pill is-dto';
                    pill.textContent = `📦 ${dtoName}`;
                    dtoRow.appendChild(pill);
                });
                block.appendChild(dtoRow);
            }
            el.inspectorBody.appendChild(block);

            const field = document.createElement('div');
            field.className = 'usim-dm-field';
            field.innerHTML = '<label>Relation Label</label><input type="text" id="dm-edge-label-input">';
            const input = field.querySelector('input');
            input.value = edge.label || '';
            input.addEventListener('change', () => {
                const next = input.value.trim();
                edge.label = next || edge.default_label;
                if (edge.manual) {
                    const m = state.manualEdges.find((x) => x.id === edge.id);
                    if (m) m.label = edge.label;
                } else if (next && next !== edge.default_label) {
                    state.edgeLabelOverrides[edge.id] = next;
                } else {
                    delete state.edgeLabelOverrides[edge.id];
                }
                markDirty();
                renderGraph();
            });
            el.inspectorBody.appendChild(field);

            if (state.perspective === 'free') {
                const portOptsHtml = '<option value="">Auto</option>'
                    + NODE_PORTS.map((p) => `<option value="${p.id}">${p.id}</option>`).join('');
                const currentPorts = state.edgePorts[edge.id] || {};

                const makePortField = (labelText, key) => {
                    const wrap = document.createElement('div');
                    wrap.className = 'usim-dm-field';
                    const lbl = document.createElement('label');
                    lbl.textContent = labelText;
                    const sel = document.createElement('select');
                    sel.innerHTML = portOptsHtml;
                    sel.value = currentPorts[key] || '';
                    sel.addEventListener('change', () => {
                        const entry = { ...(state.edgePorts[edge.id] || {}) };
                        if (sel.value && NODE_PORT_MAP.has(sel.value)) {
                            entry[key] = sel.value;
                            edge[key] = sel.value;
                        } else {
                            delete entry[key];
                            delete edge[key];
                        }
                        if (Object.keys(entry).length > 0) {
                            state.edgePorts[edge.id] = entry;
                        } else {
                            delete state.edgePorts[edge.id];
                        }
                        markDirty();
                        renderGraph();
                    });
                    wrap.append(lbl, sel);
                    return wrap;
                };

                el.inspectorBody.append(
                    makePortField('Source Port (Free mode)', 'source_port'),
                    makePortField('Target Port (Free mode)', 'target_port'),
                );
            }

            if (edge.manual) {
                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'usim-dm-btn is-danger';
                del.textContent = 'Delete Manual Edge';
                del.addEventListener('click', () => {
                    state.edges = state.edges.filter((e) => e.id !== edge.id);
                    state.manualEdges = state.manualEdges.filter((e) => e.id !== edge.id);
                    delete state.edgePorts[edge.id];
                    state.selectedEdgeId = null;
                    markDirty();
                    renderGraph();
                    renderInspector();
                });
                el.inspectorBody.appendChild(del);
            }
            return;
        }

        const node = state.nodes.find((n) => n.id === state.selectedNodeId)
            || state.lastDisplay.displayNodes.find((n) => n.id === state.selectedNodeId);
        if (!node) {
            el.inspectorBadge.textContent = '';
            el.inspectorBody.innerHTML = '<div class="usim-dm-empty">Click any node, package, or edge to inspect details. Double-click a Screen to open the Designer, a package header to collapse/expand, or any Service/method to jump to code.</div>';
            return;
        }

        // Dedicated ERD Table Inspector
        if (node.type === 'table') {
            const tbl = node.erdTable || node.meta || {};
            el.inspectorBadge.textContent = tbl.is_pivot ? 'pivot table' : (tbl.is_system ? 'system table' : 'table');

            const head = document.createElement('div');
            head.className = 'usim-dm-detail-block';
            head.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path"></div>';
            head.querySelector('.usim-dm-detail-title').textContent = `🗄 ${node.label}`;
            head.querySelector('.usim-dm-detail-path').textContent = [
                tbl.model_fqcn ? `Model: ${tbl.model_fqcn}` : 'No Eloquent Model',
                tbl.migrated === false ? 'Unmigrated (from Model AST)' : `Connection: ${tbl.connection || 'default'}`,
            ].join(' · ');

            if (node.file) {
                const acts = document.createElement('div');
                acts.className = 'usim-dm-actions';
                const btnOpen = document.createElement('button');
                btnOpen.type = 'button';
                btnOpen.className = 'usim-dm-btn is-primary';
                btnOpen.textContent = '↗ Open Model';
                btnOpen.addEventListener('click', () => openCode({ file: node.file, line: node.line || 1 }));
                acts.appendChild(btnOpen);
                head.appendChild(acts);
            }
            el.inspectorBody.appendChild(head);

            const cols = Array.isArray(tbl.columns) ? tbl.columns : [];
            const colSec = createDetailSection(`Columns (${cols.length})`);
            const colList = document.createElement('div');
            colList.className = 'usim-dm-list';
            cols.forEach((col) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                const flags = [
                    col.pk ? 'PK' : null,
                    col.fk ? `FK → ${col.fk_table || '?'}` : null,
                    col.unique ? 'UNIQUE' : null,
                    col.index ? 'INDEX' : null,
                    col.nullable ? 'NULL' : 'NOT NULL',
                    col.cast ? `cast:${col.cast}` : null,
                ].filter(Boolean).join(' · ');
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = `${col.name}: ${col.type}`;
                item.lastChild.textContent = flags;
                colList.appendChild(item);
            });
            colSec.appendChild(colList);
            el.inspectorBody.appendChild(colSec);

            const rels = (state.lastDisplay.displayEdges || []).filter((e) => e.from === node.id || e.to === node.id);
            if (rels.length > 0) {
                const relSec = createDetailSection(`Relations (${rels.length})`);
                const relList = document.createElement('div');
                relList.className = 'usim-dm-list';
                rels.forEach((r) => {
                    const otherId = r.from === node.id ? r.to : r.from;
                    const otherName = otherId.replace(/^table:/, '');
                    const dir = r.from === node.id ? '→' : '←';
                    const item = document.createElement('div');
                    item.className = 'usim-dm-list-item';
                    item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                    item.firstChild.textContent = `${dir} ${otherName}`;
                    item.lastChild.textContent = `${r.label}${r.on_delete ? ` · onDelete: ${r.on_delete}` : ''}`;
                    item.addEventListener('click', () => {
                        state.selectedNodeId = otherId;
                        renderGraph();
                        renderInspector();
                    });
                    relList.appendChild(item);
                });
                relSec.appendChild(relList);
                el.inspectorBody.appendChild(relSec);
            }
            return;
        }

        el.inspectorBadge.textContent = isVendorNode(node) ? `«vendor» ${node.type}` : node.type;

        const head = document.createElement('div');
        head.className = 'usim-dm-detail-block';
        head.innerHTML = '<div class="usim-dm-detail-title"></div><div class="usim-dm-detail-path"></div>';
        head.querySelector('.usim-dm-detail-title').textContent = node.label;
        head.querySelector('.usim-dm-detail-path').textContent = node.relative_file || node.id;

        if (isVendorNode(node)) {
            const note = document.createElement('div');
            note.className = 'usim-dm-field-hint';
            note.textContent = node.meta?.overridden_by
                ? 'Vendor class (read-only) — overridden by your app.'
                : 'Framework vendor class (read-only). Double-click to inspect source.';
            head.appendChild(note);
        }

        const actions = document.createElement('div');
        actions.className = 'usim-dm-actions';
        if (node.type === 'screen' && node.meta?.has_layout && node.meta?.editable !== false && !isVendorNode(node)) {
            const btnD = document.createElement('button');
            btnD.type = 'button';
            btnD.className = 'usim-dm-btn is-primary';
            btnD.textContent = '⚡ Open Designer';
            btnD.addEventListener('click', () => openScreenDesigner(node));
            actions.appendChild(btnD);
        }
        if (node.type === 'screen' && isVendorNode(node) && !node.meta?.overridden_by) {
            const btnExt = document.createElement('button');
            btnExt.type = 'button';
            btnExt.className = 'usim-dm-btn is-primary';
            btnExt.textContent = '✨ Extend in App';
            btnExt.addEventListener('click', async () => {
                const rel = String(node.relative_file || node.id || '')
                    .replace(/^.*Screens\//, '')
                    .replace(/\.php$/i, '');
                if (!rel) return;
                btnExt.disabled = true;
                try {
                    const data = await apiFetch('/scaffold', {
                        method: 'POST',
                        body: JSON.stringify({
                            kind: 'extend',
                            params: { target: `screen:${rel}` },
                        }),
                    });
                    if (data.graph) {
                        applyGraphData(data.graph, true);
                    }
                    showToast(data.message || `Extended ${rel} into app/.`, 'success');
                } catch (err) {
                    showToast(err.message || 'Failed to extend vendor screen.', 'error');
                } finally {
                    btnExt.disabled = false;
                }
            });
            actions.appendChild(btnExt);
        }
        if (node.type === 'screen' && node.meta?.slug) {
            const linkL = document.createElement('a');
            linkL.className = 'usim-dm-btn';
            linkL.href = node.meta.slug;
            linkL.target = '_blank';
            linkL.rel = 'noopener';
            linkL.textContent = '↗ Live';
            actions.appendChild(linkL);
        }
        if (node.file) {
            const btnC = document.createElement('button');
            btnC.type = 'button';
            btnC.className = 'usim-dm-btn';
            btnC.textContent = '</> Open Code';
            btnC.addEventListener('click', () => openCode({ file: node.file, line: node.line || 1 }));
            actions.appendChild(btnC);
        }
        if (node.meta?.layout_path) {
            const btnY = document.createElement('button');
            btnY.type = 'button';
            btnY.className = 'usim-dm-btn';
            btnY.textContent = '📄 YAML';
            btnY.addEventListener('click', () => openCode({ file: node.meta.layout_path, line: 1 }));
            actions.appendChild(btnY);
        }
        const btnSlice = document.createElement('button');
        btnSlice.type = 'button';
        btnSlice.className = 'usim-dm-btn';
        btnSlice.textContent = '🔬 Vertical Slice';
        btnSlice.addEventListener('click', () => openVerticalSlice({ kind: 'node', id: node.id }));
        actions.appendChild(btnSlice);
        head.appendChild(actions);
        el.inspectorBody.appendChild(head);

        // Data Contracts (DTOs) & DI Wiring (Providers)
        const contractInfo = state.lastDisplay.contracts?.nodeContracts?.get(node.id)
            || computeContractsMetadata(state.nodes, state.edges, { vendorMode: state.view.vendor_mode }).nodeContracts.get(node.id);
        if (contractInfo && contractInfo.dtos.length > 0) {
            const sec = createDetailSection(`Data Contracts / DTOs (${contractInfo.dtos.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            contractInfo.dtos.forEach((dto) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = `📦 ${dto.label}`;
                item.lastChild.textContent = dto.relative_file || dto.subtitle || '';
                item.addEventListener('click', () => openVerticalSlice({ kind: 'node', id: node.id }));
                item.addEventListener('dblclick', () => {
                    if (dto.file) openCode({ file: dto.file, line: dto.line || 1 });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }
        if (contractInfo && Array.isArray(contractInfo.enums) && contractInfo.enums.length > 0) {
            const sec = createDetailSection(`Enums (${contractInfo.enums.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            contractInfo.enums.forEach((en) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = `🏷 ${en.label}`;
                item.lastChild.textContent = en.subtitle || en.relative_file || '';
                item.addEventListener('click', () => {
                    state.selectedNodeId = en.id;
                    state.selectedGroupId = null;
                    renderGraph();
                    renderInspector();
                });
                item.addEventListener('dblclick', () => {
                    if (en.file) openCode({ file: en.file, line: en.line || 1 });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }
        if (node.type === 'enum' && Array.isArray(node.meta?.cases) && node.meta.cases.length > 0) {
            const sec = createDetailSection(`Enum Cases (${node.meta.cases.length}) · dblclick → code`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.cases.forEach((c) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                const valTxt = c.value !== null && c.value !== undefined
                    ? ` = ${typeof c.value === 'string' ? `'${c.value}'` : c.value}`
                    : '';
                item.firstChild.textContent = `${c.name}${valTxt}`;
                item.lastChild.textContent = `line ${c.line || 1}`;
                item.addEventListener('dblclick', () => {
                    if (node.file) openCode({ file: node.file, line: c.line || 1 });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);

            const hint = document.createElement('div');
            hint.className = 'usim-dm-path-preview';
            const relEnumRef = node.folder ? `${node.folder}/${node.label}` : node.label;
            hint.innerHTML = `Select: <strong>${node.label}::options()</strong><br>CRUD field: <strong>status:enum(${relEnumRef})</strong>`;
            el.inspectorBody.appendChild(hint);
        }
        if (contractInfo && contractInfo.providers.length > 0) {
            const sec = createDetailSection(`DI Wiring / Providers (${contractInfo.providers.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            contractInfo.providers.forEach((prov) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = `🔌 ${prov.label}`;
                item.lastChild.textContent = prov.subtitle || prov.relative_file || '';
                item.addEventListener('dblclick', () => {
                    if (prov.file) openCode({ file: prov.file, line: prov.line || 1 });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Bindings (ServiceProviders / USIM Config)
        if (Array.isArray(node.meta?.bindings) && node.meta.bindings.length > 0) {
            const sec = createDetailSection(`Bindings (${node.meta.bindings.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.bindings.forEach((b) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                const abs = String(b.abstract || '').split('\\').pop();
                const con = String(b.concrete || '').split('\\').pop();
                item.textContent = `${abs} → ${con}`;
                if (node.file && b.line) {
                    item.addEventListener('dblclick', () => openCode({ file: node.file, line: b.line }));
                }
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Tables / Files / Models (Data Stores)
        if (Array.isArray(node.meta?.tables) && node.meta.tables.length > 0) {
            const label = node.meta?.store_kind === 'file' ? 'Files / Disks' : 'Tables';
            const sec = createDetailSection(`${label} (${node.meta.tables.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.tables.forEach((tbl) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.textContent = tbl;
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Methods
        if (Array.isArray(node.meta?.methods) && node.meta.methods.length > 0) {
            const sec = createDetailSection(`Methods (${node.meta.methods.length}) · dblclick → code`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.methods.forEach((m) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                const ret = m.return_type ? `: ${m.return_type}` : '';
                item.innerHTML = '<div></div><div class="usim-dm-list-sub"></div>';
                item.firstChild.textContent = `${m.name}(${m.params || ''})${ret}`;
                item.lastChild.textContent = `${m.visibility} · line ${m.line}`;
                item.addEventListener('dblclick', () => {
                    if (node.file) openCode({ file: node.file, method: m.name, line: m.line });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Properties / DTO fields
        if (Array.isArray(node.meta?.properties) && node.meta.properties.length > 0) {
            const sec = createDetailSection(`Properties (${node.meta.properties.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            node.meta.properties.forEach((p) => {
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.textContent = `${p.type ? p.type + ' ' : ''}$${p.name}`;
                item.addEventListener('dblclick', () => {
                    if (node.file) openCode({ file: node.file, property: p.name, line: p.line });
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }

        // Connected edges
        const relEdges = state.edges.filter((e) => e.from === node.id || e.to === node.id);
        if (relEdges.length > 0) {
            const sec = createDetailSection(`Relations (${relEdges.length})`);
            const list = document.createElement('div');
            list.className = 'usim-dm-list';
            relEdges.forEach((e) => {
                const otherId = e.from === node.id ? e.to : e.from;
                const other = state.nodes.find((n) => n.id === otherId);
                const dir = e.from === node.id ? '→' : '←';
                const item = document.createElement('div');
                item.className = 'usim-dm-list-item';
                item.textContent = `${dir} ${other?.label || otherId} (${e.label})`;
                item.addEventListener('click', () => {
                    state.selectedEdgeId = e.id;
                    state.selectedNodeId = null;
                    state.selectedGroupId = null;
                    renderGraph();
                    renderInspector();
                });
                list.appendChild(item);
            });
            sec.appendChild(list);
            el.inspectorBody.appendChild(sec);
        }
    }

    function createDetailSection(title) {
        const sec = document.createElement('div');
        sec.className = 'usim-dm-detail-block';
        const h = document.createElement('div');
        h.className = 'usim-dm-section-title';
        h.textContent = title;
        sec.appendChild(h);
        return sec;
    }

    async function saveMapLayout({ silent = false } = {}) {
        clearTimeout(autoSaveTimer);
        autoSaveTimer = null;

        if (state.isSaving) {
            state.pendingSave = true;
            return activeSavePromise;
        }

        const myChangeSeq = state.changeSeq;
        state.isSaving = true;
        if (el.saveBtn) el.saveBtn.disabled = true;
        if (el.dirtyBadge) el.dirtyBadge.hidden = true;
        setSaveStatus('saving', 'Saving…');

        const positions = {};
        state.nodes.forEach((n) => {
            positions[n.id] = { x: Math.round(n.x), y: Math.round(n.y) };
        });
        const viewportToSave = state.perspective === 'free'
            ? { ...state.viewport }
            : (state.freeViewport ? { ...state.freeViewport } : { ...state.viewport });

        activeSavePromise = (async () => {
            try {
                const data = await apiFetch('/layout', {
                    method: 'POST',
                    body: JSON.stringify({
                        viewport: viewportToSave,
                        view: state.view,
                        folders: state.folders,
                        groups: state.groups,
                        nodes: positions,
                        edge_labels: state.edgeLabelOverrides,
                        edge_ports: state.edgePorts,
                        manual_edges: state.manualEdges,
                        manual_stores: state.manualStores,
                    }),
                });
                state.hasSavedMap = true;
                if (state.perspective === 'free') {
                    state.freeViewport = { ...state.viewport };
                }
                if (state.changeSeq === myChangeSeq) {
                    clearDirty();
                    setSaveStatus('saved', '✓ Saved');
                } else {
                    state.pendingSave = true;
                }
                if (!silent) {
                    showToast(`Saved ${data.map_file || 'usim-map.yaml'}.`, 'success');
                }
            } catch (err) {
                state.dirty = true;
                if (el.dirtyBadge) el.dirtyBadge.hidden = false;
                if (el.saveBtn) el.saveBtn.disabled = false;
                setSaveStatus('error', 'Save failed');
                showToast(err.message, 'error');
            } finally {
                state.isSaving = false;
                activeSavePromise = null;
                if (state.pendingSave) {
                    state.pendingSave = false;
                    saveMapLayout({ silent: true });
                }
            }
        })();

        return activeSavePromise;
    }

    function resolveInitialFolderForModal() {
        if (state.activeFolder) return state.activeFolder;
        if (state.selectedGroupId) {
            const grp = state.lastDisplay.groups.find((g) => g.id === state.selectedGroupId);
            if (grp && grp.folder && !isVendorNode(grp)) return grp.folder;
        }
        if (state.selectedNodeId) {
            const node = state.nodes.find((n) => n.id === state.selectedNodeId);
            if (node && node.folder && !isVendorNode(node)) return node.folder;
        }
        return '';
    }

    function ensureFolderDeclared(folderName) {
        const clean = normalizeFolderName(folderName);
        if (!clean) return '';
        const exists = state.folders.some((f) => f.toLowerCase() === clean.toLowerCase());
        if (!exists) {
            state.folders.push(clean);
            state.folders.sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));
            markDirty();
            renderFoldersList();
        }
        return clean;
    }

    function escapeHtmlAttr(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function wireCrudFieldBuilder({
        appEnums = [],
        appModels = [],
        appServices = [],
        folderSel,
        newFolderInput,
        nameInput,
        driverSel,
        getEffectiveFolder,
    }) {
        const builderEl = el.scaffoldFields.querySelector('#dm-crud-fields-builder');
        const rowsWrap = el.scaffoldFields.querySelector('#dm-crud-field-rows');
        const addBtn = el.scaffoldFields.querySelector('#dm-crud-add-field');
        const toggleRawBtn = el.scaffoldFields.querySelector('#dm-crud-toggle-raw');
        const visualWrap = el.scaffoldFields.querySelector('#dm-crud-visual-wrap');
        const rawWrap = el.scaffoldFields.querySelector('#dm-crud-raw-wrap');
        const rawInput = el.scaffoldFields.querySelector('[data-f="fields_raw"]');
        const countBadge = el.scaffoldFields.querySelector('#dm-crud-field-count');
        const dslPreview = el.scaffoldFields.querySelector('#dm-crud-dsl-preview');
        const errBanner = el.scaffoldFields.querySelector('#dm-crud-fb-error');
        const modelInput = el.scaffoldFields.querySelector('[data-f="model"]');
        const domainWarn = el.scaffoldFields.querySelector('#dm-crud-domain-req-warn');

        if (!builderEl || !rowsWrap) return;
        builderEl.dataset.mode = 'visual';

        const typeSelectOptionsHtml = CRUD_FIELD_TYPE_GROUPS.map(
            (group) => `<optgroup label="${escapeHtmlAttr(group.label)}">${group.options
                .map((opt) => `<option value="${escapeHtmlAttr(opt.value)}">${escapeHtmlAttr(opt.label)}</option>`)
                .join('')}</optgroup>`,
        ).join('');

        const enumOptions = appEnums.map((en) => {
            const ref = en.folder ? `${en.folder}/${en.label}` : en.label;
            const caseList = Array.isArray(en.meta?.cases)
                ? en.meta.cases.slice(0, 3).map((c) => c.name).join(', ')
                : '';
            return {
                value: ref,
                label: caseList ? `${ref} (${caseList})` : ref,
                short: en.label,
            };
        });
        enumOptions.push({
            value: 'Idei\\Usim\\Enums\\Style',
            label: 'Idei\\Usim\\Enums\\Style (built-in)',
            short: 'Style',
        });

        const modelOptions = appModels.map((m) => ({
            value: m.service_ref || m.ref,
            modelRef: m.ref,
            label: m.service_ref
                ? `${m.ref} (${m.table}) — via ${m.service_ref}`
                : `${m.ref} (${m.table}) — auto LookupService`,
        }));
        const matchedServiceRefs = new Set(appModels.map((m) => String(m.service_ref || '').toLowerCase()).filter(Boolean));
        const standaloneServices = appServices
            .map((s) => {
                const ref = s.folder ? `${s.folder}/${s.label}` : s.label;
                return { value: ref, label: ref };
            })
            .filter((s) => !matchedServiceRefs.has(s.value.toLowerCase()));

        const buildEnumOptionsHtml = (selectedValue) => {
            const opts = ['<option value="">Select Enum…</option>'];
            const knownValues = new Set();
            enumOptions.forEach((en) => {
                knownValues.add(en.value);
                opts.push(`<option value="${escapeHtmlAttr(en.value)}">${escapeHtmlAttr(en.label)}</option>`);
            });
            opts.push('<option value="__custom__">Custom Enum FQCN…</option>');
            const isCustom = Boolean(selectedValue && !knownValues.has(selectedValue));
            return { html: opts.join(''), isCustom };
        };

        const buildRelationOptionsHtml = (selectedValue) => {
            const opts = ['<option value="">Select related Model / Service…</option>'];
            const knownValues = new Set();
            if (modelOptions.length > 0) {
                opts.push(`<optgroup label="Eloquent Models">${modelOptions.map((m) => {
                    knownValues.add(m.value);
                    return `<option value="${escapeHtmlAttr(m.value)}">${escapeHtmlAttr(m.label)}</option>`;
                }).join('')}</optgroup>`);
            }
            if (standaloneServices.length > 0) {
                opts.push(`<optgroup label="Application Services">${standaloneServices.map((s) => {
                    knownValues.add(s.value);
                    return `<option value="${escapeHtmlAttr(s.value)}">${escapeHtmlAttr(s.label)}</option>`;
                }).join('')}</optgroup>`);
            }
            opts.push('<option value="__custom__">Custom Model / Service…</option>');
            const isCustom = Boolean(selectedValue && !knownValues.has(selectedValue));
            return { html: opts.join(''), isCustom };
        };

        const syncDomainRequirement = () => {
            const hasExistingModel = Boolean(modelInput?.value.trim());
            if (driverSel) {
                driverSel.disabled = hasExistingModel;
            }
            const effectiveFolder = getEffectiveFolder();
            const hasSlashInName = String(nameInput?.value || '').includes('/');
            if (domainWarn) {
                if (!hasExistingModel && !effectiveFolder && !hasSlashInName) {
                    domainWarn.textContent = 'Folder / Domain is required for new stacks (--with-stack). Select or create one above.';
                    domainWarn.hidden = false;
                } else {
                    domainWarn.hidden = true;
                }
            }
        };

        const readAllRowStates = () => Array.from(rowsWrap.children).map((item) => item._getState());

        const syncDslPreview = () => {
            const states = readAllRowStates();
            const result = serializeCrudFieldsSpec(states);
            const nonEmptyCount = states.filter((s) => String(s.name || '').trim() !== '').length;
            if (countBadge) countBadge.textContent = String(nonEmptyCount);
            if (dslPreview) dslPreview.textContent = result.spec || '—';
            if (rawInput && builderEl.dataset.mode === 'visual') {
                rawInput.value = result.spec;
            }
            if (errBanner) {
                if (result.errors.length > 0) {
                    errBanner.textContent = result.errors[0];
                    errBanner.hidden = false;
                } else {
                    errBanner.hidden = true;
                }
            }
            return result;
        };

        builderEl._collectResult = () => syncDslPreview();

        const buildSummaryPillsHtml = (st) => {
            const caps = getCrudFieldTypeCapabilities(st.type);
            const pills = [];
            if (caps.supportsAspect) {
                pills.push(`<span class="usim-dm-fb-pill">${escapeHtmlAttr(st.aspect || 'Free')}</span>`);
            }
            if (caps.supportsEnum) {
                if (st.enumRef) {
                    const short = st.enumRef.split(/[\\/]/).pop();
                    pills.push(`<span class="usim-dm-fb-pill">🏷 ${escapeHtmlAttr(short)}</span>`);
                } else {
                    pills.push('<span class="usim-dm-fb-pill is-warn">Pick Enum</span>');
                }
            }
            if (caps.supportsRelation) {
                if (st.relationTarget) {
                    const short = st.relationTarget.split(/[\\/]/).pop();
                    pills.push(`<span class="usim-dm-fb-pill">→ ${escapeHtmlAttr(short)}</span>`);
                } else {
                    pills.push('<span class="usim-dm-fb-pill is-warn">Pick Model</span>');
                }
            }
            if (caps.supportsLength) {
                if (st.minLength || st.maxLength) {
                    const minTxt = st.minLength ? String(st.minLength) : '0';
                    const maxTxt = st.maxLength ? String(st.maxLength) : '∞';
                    pills.push(`<span class="usim-dm-fb-pill">${escapeHtmlAttr(minTxt)}..${escapeHtmlAttr(maxTxt)}</span>`);
                }
                if (st.pattern) {
                    pills.push('<span class="usim-dm-fb-pill">regex</span>');
                }
            }
            if (caps.supportsDbIndex) {
                if (st.unique) pills.push('<span class="usim-dm-fb-pill">unique</span>');
                if (st.index) pills.push('<span class="usim-dm-fb-pill">index</span>');
            }
            return pills.join('');
        };

        const addFieldRow = (initial = {}) => {
            const rowState = {
                name: String(initial.name || ''),
                type: String(initial.type || 'string'),
                nullable: Boolean(initial.nullable),
                maxLength: initial.maxLength != null ? String(initial.maxLength) : '',
                minLength: initial.minLength != null ? String(initial.minLength) : '',
                pattern: String(initial.pattern || ''),
                unique: Boolean(initial.unique),
                index: Boolean(initial.index),
                aspect: String(initial.aspect || ''),
                enumRef: String(initial.enumRef || ''),
                relationTarget: String(initial.relationTarget || ''),
            };

            let typeManuallyChosen = Boolean(initial.name && initial.type);
            let nameManuallyEdited = Boolean(initial.name);
            let drawerOpen = Boolean(initial.openDrawer);

            const item = document.createElement('div');
            item.className = 'usim-dm-fb-item';
            item.innerHTML = `
                <div class="usim-dm-fb-row-main">
                    <div class="usim-dm-fb-order">
                        <button type="button" data-fb-act="up" title="Move up">▲</button>
                        <button type="button" data-fb-act="down" title="Move down">▼</button>
                    </div>
                    <input type="text" data-fb="name" placeholder="fieldName" value="${escapeHtmlAttr(rowState.name)}">
                    <select data-fb="type">${typeSelectOptionsHtml}</select>
                    <div class="usim-dm-fb-null-cell">
                        <input type="checkbox" data-fb="nullable" title="Nullable (?)">
                    </div>
                    <div class="usim-dm-fb-opts-cell">
                        <div class="usim-dm-fb-summary" data-fb-summary></div>
                        <button type="button" class="usim-dm-btn is-compact is-ghost usim-dm-fb-opt-btn" data-fb-act="options" title="Configure type options">⚙</button>
                    </div>
                    <button type="button" class="usim-dm-btn is-compact is-ghost" data-fb-act="remove" title="Remove field">✕</button>
                </div>
                <div class="usim-dm-fb-drawer" data-fb-drawer hidden></div>
            `;

            const nameEl = item.querySelector('[data-fb="name"]');
            const typeEl = item.querySelector('[data-fb="type"]');
            const nullEl = item.querySelector('[data-fb="nullable"]');
            const summaryEl = item.querySelector('[data-fb-summary]');
            const optBtn = item.querySelector('[data-fb-act="options"]');
            const drawerEl = item.querySelector('[data-fb-drawer]');

            typeEl.value = rowState.type;
            nullEl.checked = rowState.nullable;

            const refreshRowMeta = () => {
                const caps = getCrudFieldTypeCapabilities(rowState.type);
                nullEl.disabled = !caps.supportsNullable;
                if (!caps.supportsNullable) {
                    rowState.nullable = false;
                    nullEl.checked = false;
                }
                optBtn.hidden = !caps.hasAnyOptions;
                optBtn.classList.toggle('is-active', drawerOpen);
                drawerEl.hidden = !drawerOpen || !caps.hasAnyOptions;
                summaryEl.innerHTML = buildSummaryPillsHtml(rowState);

                const check = serializeCrudFieldRow(rowState);
                const isBlank = !rowState.name && !rowState.enumRef && !rowState.relationTarget;
                item.classList.toggle('is-invalid', !isBlank && Boolean(check.error));
                syncDslPreview();
            };

            const renderDrawer = () => {
                const caps = getCrudFieldTypeCapabilities(rowState.type);
                drawerEl.innerHTML = '';
                if (!caps.hasAnyOptions) return;

                if (caps.supportsAspect) {
                    const isPreset = CRUD_IMAGE_ASPECT_PRESETS.some((p) => p.value === rowState.aspect && p.value !== '__custom__');
                    const activePreset = isPreset ? rowState.aspect : '__custom__';
                    const chipsHtml = CRUD_IMAGE_ASPECT_PRESETS.map(
                        (p) => `<button type="button" class="usim-dm-fb-aspect-chip ${activePreset === p.value ? 'is-active' : ''}" data-aspect-preset="${escapeHtmlAttr(p.value)}">${escapeHtmlAttr(p.label)}</button>`,
                    ).join('');

                    drawerEl.innerHTML = `
                        <div class="usim-dm-fb-opt-field">
                            <label>Image Aspect Ratio (Cropper)</label>
                            <div class="usim-dm-fb-aspect-chips">${chipsHtml}</div>
                        </div>
                        <div class="usim-dm-fb-opt-field" data-fb-custom-aspect ${activePreset === '__custom__' ? '' : 'hidden'}>
                            <label>Custom Aspect (W:H)</label>
                            <input type="text" data-fb-opt="aspect_custom" placeholder="e.g. 21:9" value="${escapeHtmlAttr(isPreset ? '' : rowState.aspect)}">
                        </div>
                    `;

                    const customWrap = drawerEl.querySelector('[data-fb-custom-aspect]');
                    const customInput = drawerEl.querySelector('[data-fb-opt="aspect_custom"]');
                    drawerEl.querySelectorAll('[data-aspect-preset]').forEach((chip) => {
                        chip.addEventListener('click', () => {
                            const val = chip.getAttribute('data-aspect-preset') || '';
                            drawerEl.querySelectorAll('[data-aspect-preset]').forEach((c) => c.classList.toggle('is-active', c === chip));
                            if (val === '__custom__') {
                                customWrap.hidden = false;
                                rowState.aspect = customInput.value.trim();
                                customInput.focus();
                            } else {
                                customWrap.hidden = true;
                                rowState.aspect = val;
                            }
                            refreshRowMeta();
                        });
                    });
                    customInput?.addEventListener('input', () => {
                        rowState.aspect = customInput.value.trim();
                        refreshRowMeta();
                    });
                } else if (caps.supportsEnum) {
                    const { html: enumOptsHtml, isCustom } = buildEnumOptionsHtml(rowState.enumRef);
                    drawerEl.innerHTML = `
                        <div class="usim-dm-fb-opt-grid">
                            <div class="usim-dm-fb-opt-field">
                                <label>BackedEnum Class</label>
                                <select data-fb-opt="enum_select">${enumOptsHtml}</select>
                            </div>
                            <div class="usim-dm-fb-opt-field" data-fb-custom-enum ${isCustom ? '' : 'hidden'}>
                                <label>Custom Enum Class</label>
                                <input type="text" data-fb-opt="enum_custom" placeholder="Editorial/ArticleStatus" value="${escapeHtmlAttr(isCustom ? rowState.enumRef : '')}">
                            </div>
                        </div>
                        <div class="usim-dm-fb-inline-checks">
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="unique" ${rowState.unique ? 'checked' : ''}> Unique</label>
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="index" ${rowState.index ? 'checked' : ''}> Index</label>
                        </div>
                    `;
                    const enumSel = drawerEl.querySelector('[data-fb-opt="enum_select"]');
                    const customWrap = drawerEl.querySelector('[data-fb-custom-enum]');
                    const customInput = drawerEl.querySelector('[data-fb-opt="enum_custom"]');
                    enumSel.value = isCustom ? '__custom__' : rowState.enumRef;
                    enumSel.addEventListener('change', () => {
                        if (enumSel.value === '__custom__') {
                            customWrap.hidden = false;
                            rowState.enumRef = customInput.value.trim();
                            customInput.focus();
                        } else {
                            customWrap.hidden = true;
                            rowState.enumRef = enumSel.value;
                            if (!nameManuallyEdited && rowState.enumRef) {
                                const short = rowState.enumRef.split(/[\\/]/).pop() || '';
                                const suggested = short ? short.charAt(0).toLowerCase() + short.slice(1) : '';
                                if (suggested) {
                                    rowState.name = suggested;
                                    nameEl.value = suggested;
                                }
                            }
                        }
                        refreshRowMeta();
                    });
                    customInput?.addEventListener('input', () => {
                        rowState.enumRef = customInput.value.trim();
                        refreshRowMeta();
                    });
                } else if (caps.supportsRelation) {
                    const { html: relOptsHtml, isCustom } = buildRelationOptionsHtml(rowState.relationTarget);
                    const relTitle = rowState.type === 'many' ? 'Target Model / Service (M:N BelongsToMany)' : 'Target Model / Service (1:N BelongsTo)';
                    drawerEl.innerHTML = `
                        <div class="usim-dm-fb-opt-grid">
                            <div class="usim-dm-fb-opt-field">
                                <label>${relTitle}</label>
                                <select data-fb-opt="rel_select">${relOptsHtml}</select>
                            </div>
                            <div class="usim-dm-fb-opt-field" data-fb-custom-rel ${isCustom ? '' : 'hidden'}>
                                <label>Custom Model / Service</label>
                                <input type="text" data-fb-opt="rel_custom" placeholder="Catalog/Category or Catalog/CategoryService" value="${escapeHtmlAttr(isCustom ? rowState.relationTarget : '')}">
                            </div>
                        </div>
                        ${caps.supportsDbIndex ? `<div class="usim-dm-fb-inline-checks">
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="unique" ${rowState.unique ? 'checked' : ''}> Unique (1:1)</label>
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="index" ${rowState.index ? 'checked' : ''}> Index</label>
                        </div>` : ''}
                    `;
                    const relSel = drawerEl.querySelector('[data-fb-opt="rel_select"]');
                    const customWrap = drawerEl.querySelector('[data-fb-custom-rel]');
                    const customInput = drawerEl.querySelector('[data-fb-opt="rel_custom"]');
                    relSel.value = isCustom ? '__custom__' : rowState.relationTarget;
                    relSel.addEventListener('change', () => {
                        if (relSel.value === '__custom__') {
                            customWrap.hidden = false;
                            rowState.relationTarget = customInput.value.trim();
                            customInput.focus();
                        } else {
                            customWrap.hidden = true;
                            rowState.relationTarget = relSel.value;
                            if (!nameManuallyEdited && rowState.relationTarget) {
                                const suggested = suggestRelationFieldName(rowState.relationTarget, rowState.type);
                                if (suggested) {
                                    rowState.name = suggested;
                                    nameEl.value = suggested;
                                }
                            }
                        }
                        refreshRowMeta();
                    });
                    customInput?.addEventListener('input', () => {
                        rowState.relationTarget = customInput.value.trim();
                        refreshRowMeta();
                    });
                } else if (caps.supportsLength) {
                    const isPresetPat = CRUD_PATTERN_PRESETS.some((p) => p.value === rowState.pattern && p.value !== '__custom__');
                    const patSelectVal = isPresetPat ? rowState.pattern : '__custom__';
                    const patOptsHtml = CRUD_PATTERN_PRESETS.map(
                        (p) => `<option value="${escapeHtmlAttr(p.value)}">${escapeHtmlAttr(p.label)}</option>`,
                    ).join('');

                    drawerEl.innerHTML = `
                        <div class="usim-dm-fb-opt-grid">
                            <div class="usim-dm-fb-opt-field">
                                <label>Min Length</label>
                                <input type="number" min="1" max="65535" data-fb-opt="minLength" placeholder="Optional" value="${escapeHtmlAttr(rowState.minLength)}">
                            </div>
                            <div class="usim-dm-fb-opt-field">
                                <label>Max Length</label>
                                <input type="number" min="1" max="65535" data-fb-opt="maxLength" placeholder="255" value="${escapeHtmlAttr(rowState.maxLength)}">
                            </div>
                            <div class="usim-dm-fb-opt-field">
                                <label>Pattern (Regex)</label>
                                <select data-fb-opt="pattern_preset">${patOptsHtml}</select>
                            </div>
                        </div>
                        <div class="usim-dm-fb-opt-field" data-fb-custom-pat ${patSelectVal === '__custom__' ? '' : 'hidden'}>
                            <label>Custom Regex Pattern (without / delimiters)</label>
                            <input type="text" data-fb-opt="pattern_custom" placeholder="e.g. ^[A-Z]{2,4}-[0-9]{4}$" value="${escapeHtmlAttr(isPresetPat ? '' : rowState.pattern)}">
                        </div>
                        <div class="usim-dm-fb-inline-checks">
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="unique" ${rowState.unique ? 'checked' : ''}> Unique (DB constraint)</label>
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="index" ${rowState.index ? 'checked' : ''}> Index (DB index)</label>
                        </div>
                    `;
                    const minIn = drawerEl.querySelector('[data-fb-opt="minLength"]');
                    const maxIn = drawerEl.querySelector('[data-fb-opt="maxLength"]');
                    const patSel = drawerEl.querySelector('[data-fb-opt="pattern_preset"]');
                    const patCustomWrap = drawerEl.querySelector('[data-fb-custom-pat]');
                    const patCustomIn = drawerEl.querySelector('[data-fb-opt="pattern_custom"]');
                    patSel.value = patSelectVal;

                    minIn.addEventListener('input', () => {
                        rowState.minLength = minIn.value.trim();
                        refreshRowMeta();
                    });
                    maxIn.addEventListener('input', () => {
                        rowState.maxLength = maxIn.value.trim();
                        refreshRowMeta();
                    });
                    patSel.addEventListener('change', () => {
                        if (patSel.value === '__custom__') {
                            patCustomWrap.hidden = false;
                            rowState.pattern = patCustomIn.value.trim();
                            patCustomIn.focus();
                        } else {
                            patCustomWrap.hidden = true;
                            rowState.pattern = patSel.value;
                        }
                        refreshRowMeta();
                    });
                    patCustomIn?.addEventListener('input', () => {
                        rowState.pattern = patCustomIn.value.trim();
                        refreshRowMeta();
                    });
                } else if (caps.supportsDbIndex) {
                    drawerEl.innerHTML = `
                        <div class="usim-dm-fb-inline-checks">
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="unique" ${rowState.unique ? 'checked' : ''}> Unique (DB constraint)</label>
                            <label class="usim-dm-check"><input type="checkbox" data-fb-opt="index" ${rowState.index ? 'checked' : ''}> Index (DB index)</label>
                        </div>
                    `;
                }

                const uniqChk = drawerEl.querySelector('[data-fb-opt="unique"]');
                const idxChk = drawerEl.querySelector('[data-fb-opt="index"]');
                uniqChk?.addEventListener('change', () => {
                    rowState.unique = uniqChk.checked;
                    refreshRowMeta();
                });
                idxChk?.addEventListener('change', () => {
                    rowState.index = idxChk.checked;
                    refreshRowMeta();
                });
            };

            nameEl.addEventListener('input', () => {
                rowState.name = nameEl.value.trim();
                nameManuallyEdited = rowState.name !== '';
                if (!typeManuallyChosen && rowState.name) {
                    const guessed = suggestFieldTypeFromName(rowState.name);
                    if (guessed && guessed !== rowState.type) {
                        rowState.type = guessed;
                        typeEl.value = guessed;
                        const caps = getCrudFieldTypeCapabilities(guessed);
                        if (caps.autoOpenOptions) drawerOpen = true;
                        renderDrawer();
                    }
                }
                refreshRowMeta();
            });

            typeEl.addEventListener('change', () => {
                typeManuallyChosen = true;
                rowState.type = typeEl.value;
                const caps = getCrudFieldTypeCapabilities(rowState.type);
                if (caps.autoOpenOptions) {
                    drawerOpen = true;
                }
                renderDrawer();
                refreshRowMeta();
            });

            nullEl.addEventListener('change', () => {
                rowState.nullable = nullEl.checked;
                refreshRowMeta();
            });

            optBtn.addEventListener('click', () => {
                drawerOpen = !drawerOpen;
                if (drawerOpen && drawerEl.children.length === 0) {
                    renderDrawer();
                }
                refreshRowMeta();
            });

            item.querySelector('[data-fb-act="up"]')?.addEventListener('click', () => {
                if (item.previousElementSibling) {
                    rowsWrap.insertBefore(item, item.previousElementSibling);
                    syncDslPreview();
                }
            });
            item.querySelector('[data-fb-act="down"]')?.addEventListener('click', () => {
                if (item.nextElementSibling) {
                    rowsWrap.insertBefore(item.nextElementSibling, item);
                    syncDslPreview();
                }
            });
            item.querySelector('[data-fb-act="remove"]')?.addEventListener('click', () => {
                item.remove();
                syncDslPreview();
            });

            item._getState = () => ({ ...rowState });

            renderDrawer();
            rowsWrap.appendChild(item);
            refreshRowMeta();
            return item;
        };

        // Starter fields matching CLI defaults
        addFieldRow({ name: 'name', type: 'string' });
        addFieldRow({ name: 'description', type: 'text', nullable: true });
        addFieldRow({ name: 'active', type: 'bool' });

        addBtn?.addEventListener('click', () => {
            const added = addFieldRow({ name: '', type: 'string' });
            added.querySelector('[data-fb="name"]')?.focus();
        });

        toggleRawBtn?.addEventListener('click', () => {
            const toRaw = builderEl.dataset.mode !== 'raw';
            if (toRaw) {
                const res = syncDslPreview();
                if (rawInput) rawInput.value = res.spec;
                builderEl.dataset.mode = 'raw';
                visualWrap.hidden = true;
                rawWrap.hidden = false;
                toggleRawBtn.textContent = 'Visual Builder';
                rawInput?.focus();
            } else {
                builderEl.dataset.mode = 'visual';
                visualWrap.hidden = false;
                rawWrap.hidden = true;
                toggleRawBtn.textContent = 'Raw DSL';
                syncDslPreview();
            }
        });

        folderSel?.addEventListener('change', syncDomainRequirement);
        newFolderInput?.addEventListener('input', syncDomainRequirement);
        nameInput?.addEventListener('input', syncDomainRequirement);
        modelInput?.addEventListener('input', syncDomainRequirement);
        syncDomainRequirement();
    }

    function openScaffoldModal(kind) {
        state.activeScaffoldKind = kind;
        el.scaffoldFields.innerHTML = '';
        const modalBox = el.scaffoldModal.querySelector('.usim-dm-modal');
        if (modalBox) {
            modalBox.classList.toggle('is-wide', kind === 'enum');
            modalBox.classList.toggle('is-extra-wide', kind === 'crud');
        }

        const titles = {
            folder: 'New Folder / Domain',
            screen: 'New Screen',
            crud: 'New Master-Detail CRUD',
            extend: 'Extend Feature (usim:extend)',
            dto: 'New DTO',
            enum: 'New Enum (Select-ready)',
            request: 'New UIRequest',
            service: 'New Service',
            repository: 'New Repository',
            external_store: 'Add External / Legacy Data Store',
        };
        el.scaffoldTitle.textContent = titles[kind] || 'Create Artifact';
        el.scaffoldSubmit.textContent = kind === 'folder' ? 'Add Folder' : 'Create';

        const availableFolders = collectAvailableFolders(state.nodes, state.folders, {
            showTesting: state.view.show_testing,
        });

        if (kind === 'folder') {
            el.scaffoldFields.innerHTML = `
                <div class="usim-dm-field">
                    <label>Folder / Domain Name</label>
                    <input type="text" data-f="folder_name" placeholder="Catalog or Sales/Orders">
                    <div class="usim-dm-field-hint">Stored in <code>usim-map.yaml</code> so you can select it consistently across Screens, Enums, DTOs, Requests, Services, and Repositories without creating empty folders in <code>app/</code>.</div>
                    <div class="usim-dm-folder-warn" id="dm-folder-warn" hidden></div>
                </div>
                <div class="usim-dm-path-preview" id="dm-folder-preview">Normalized folder: <strong>—</strong></div>
            `;
            const inputEl = el.scaffoldFields.querySelector('[data-f="folder_name"]');
            const warnEl = el.scaffoldFields.querySelector('#dm-folder-warn');
            const prevEl = el.scaffoldFields.querySelector('#dm-folder-preview');
            const syncFolderPreview = () => {
                const raw = inputEl.value;
                if (!raw.trim()) {
                    prevEl.innerHTML = 'Normalized folder: <strong>—</strong>';
                    warnEl.hidden = true;
                    return;
                }
                const norm = normalizeFolderName(raw);
                if (!norm) {
                    prevEl.innerHTML = 'Normalized folder: <strong>Invalid (use letters/digits, e.g. Catalog/Orders)</strong>';
                    warnEl.hidden = true;
                    return;
                }
                prevEl.innerHTML = `Normalized folder: <strong>${escapeHtmlAttr(norm)}</strong>`;
                const sim = findSimilarFolder(norm, availableFolders);
                if (sim) {
                    warnEl.textContent = sim.kind === 'exact'
                        ? `Folder "${sim.match}" already exists.`
                        : `Similar folder "${sim.match}" already exists — make sure you want a separate one.`;
                    warnEl.hidden = false;
                } else {
                    warnEl.hidden = true;
                }
            };
            inputEl.addEventListener('input', syncFolderPreview);
            syncFolderPreview();
        } else if (kind === 'extend') {
            const targets = Array.isArray(boot.extendTargets) && boot.extendTargets.length > 0
                ? boot.extendTargets
                : [{ id: 'user', label: 'User Profile (1:1)', description: 'Decoupled user_profiles extension.', default_fields: 'document_number:string?,birth_date:date?,phone:tel?', supports_admin_crud: true, supports_onboarding: true }];
            const optionsHtml = targets.map((t) => `<option value="${t.id}">${t.label} (${t.id})</option>`).join('')
                + '<option value="__custom__">Custom target…</option>';

            el.scaffoldFields.innerHTML = `
                <div class="usim-dm-field"><label>Feature Target</label><select data-f="target_select">${optionsHtml}</select></div>
                <div class="usim-dm-field-hint" id="dm-extend-desc"></div>
                <div class="usim-dm-field" id="dm-extend-custom-wrap" hidden><label>Custom Target Slug</label><input type="text" data-f="custom_target" placeholder="screen:Auth/Register"></div>
                <div class="usim-dm-field" id="dm-extend-fields-wrap"><label>Fields Specification</label><input type="text" data-f="fields" placeholder="field:type,optional_field:type?"></div>
                <label class="usim-dm-check" id="dm-extend-admin-crud-wrap"><input type="checkbox" data-f="admin_crud"> Also scaffold Admin CRUD (--admin-crud)</label>
                <label class="usim-dm-check" id="dm-extend-onboarding-wrap"><input type="checkbox" data-f="onboarding"> Generate Onboarding Guard (--onboarding)</label>
                <label class="usim-dm-check" id="dm-extend-service-wrap"><input type="checkbox" data-f="with_service"> Also subclass Service (--with-service)</label>
                <label class="usim-dm-check" id="dm-extend-i18n-wrap"><input type="checkbox" data-f="i18n" checked> Generate EN/ES lang files</label>
                <label class="usim-dm-check" id="dm-extend-test-wrap"><input type="checkbox" data-f="test"> Generate Pest feature test (--test)</label>
            `;
            const selectEl = el.scaffoldFields.querySelector('[data-f="target_select"]');
            const descEl = el.scaffoldFields.querySelector('#dm-extend-desc');
            const customWrap = el.scaffoldFields.querySelector('#dm-extend-custom-wrap');
            const fieldsWrap = el.scaffoldFields.querySelector('#dm-extend-fields-wrap');
            const adminCrudWrap = el.scaffoldFields.querySelector('#dm-extend-admin-crud-wrap');
            const onboardingWrap = el.scaffoldFields.querySelector('#dm-extend-onboarding-wrap');
            const serviceWrap = el.scaffoldFields.querySelector('#dm-extend-service-wrap');
            const i18nWrap = el.scaffoldFields.querySelector('#dm-extend-i18n-wrap');
            const testWrap = el.scaffoldFields.querySelector('#dm-extend-test-wrap');
            const fieldsEl = el.scaffoldFields.querySelector('[data-f="fields"]');
            const syncExtendTarget = () => {
                const val = selectEl.value;
                if (val === '__custom__') {
                    customWrap.hidden = false;
                    fieldsWrap.hidden = false;
                    adminCrudWrap.hidden = false;
                    onboardingWrap.hidden = false;
                    serviceWrap.hidden = false;
                    i18nWrap.hidden = false;
                    testWrap.hidden = false;
                    descEl.textContent = 'Future or custom on-demand feature target registered for usim:extend.';
                    return;
                }
                customWrap.hidden = true;
                const match = targets.find((t) => t.id === val);
                if (match) {
                    descEl.textContent = match.description || '';
                    const isFieldsTarget = match.supports_fields !== false;
                    fieldsWrap.hidden = !isFieldsTarget;
                    adminCrudWrap.hidden = !match.supports_admin_crud;
                    onboardingWrap.hidden = !match.supports_onboarding;
                    serviceWrap.hidden = !match.supports_service;
                    i18nWrap.hidden = !isFieldsTarget;
                    testWrap.hidden = !isFieldsTarget;
                    if (isFieldsTarget && !fieldsEl.value) fieldsEl.value = match.default_fields || '';
                }
            };
            selectEl.addEventListener('change', syncExtendTarget);
            syncExtendTarget();
        } else if (kind === 'external_store') {
            el.scaffoldFields.innerHTML = `
                <div class="usim-dm-field"><label>Label</label><input type="text" data-f="label" placeholder="Legacy ERP DB"></div>
                <div class="usim-dm-field"><label>Connection / Identifier</label><input type="text" data-f="connection" placeholder="legacy_erp"></div>
                <div class="usim-dm-field"><label>Store Type</label><select data-f="store_kind"><option value="database">database (external/legacy)</option><option value="api">api / http</option><option value="file">file / json</option><option value="session">session</option><option value="memory">memory (ephemeral)</option></select></div>
                <label class="usim-dm-check"><input type="checkbox" data-f="offline" checked> Mark as offline / external</label>
            `;
        } else {
            const initialFolder = resolveInitialFolderForModal();
            const placeholders = {
                screen: 'ProductCatalog',
                crud: 'Product',
                dto: 'Product',
                enum: 'ArticleStatus',
                request: 'StoreProduct',
                service: 'Product',
                repository: 'Product',
            };
            const folderOpts = ['<option value="">(Root)</option>']
                .concat(availableFolders.map((f) => `<option value="${escapeHtmlAttr(f.name)}">${escapeHtmlAttr(f.name)}</option>`))
                .concat(['<option value="__new__">+ New folder…</option>'])
                .join('');

            let html = `
                <div class="usim-dm-field-row">
                    <div class="usim-dm-field">
                        <label>Folder / Domain</label>
                        <select data-f="folder">${folderOpts}</select>
                    </div>
                    <div class="usim-dm-field">
                        <label>Name</label>
                        <input type="text" data-f="name" placeholder="${placeholders[kind] || 'ArtifactName'}">
                    </div>
                </div>
                <div class="usim-dm-field" id="dm-new-folder-inline-wrap" hidden>
                    <label>New Folder Name (StudlyCase)</label>
                    <input type="text" data-f="new_folder" placeholder="Catalog or Sales/Orders">
                    <div class="usim-dm-folder-warn" id="dm-inline-folder-warn" hidden></div>
                </div>
                <div class="usim-dm-path-preview" id="dm-artifact-preview">Target: <strong>—</strong></div>
            `;

            const appEnums = state.nodes
                .filter((n) => n && n.type === 'enum' && !isVendorNode(n))
                .sort((a, b) => String(a.label).localeCompare(String(b.label)));
            const enumChipsHtml = appEnums.length > 0
                ? `<div class="usim-dm-enum-quick-chips" id="dm-enum-quick-chips">
                    <span class="usim-dm-enum-quick-label">Insert Enum:</span>
                    ${appEnums.map((en) => {
                        const ref = en.folder ? `${en.folder}/${en.label}` : en.label;
                        return `<button type="button" class="usim-dm-enum-quick-chip" data-enum-ref="${escapeHtmlAttr(ref)}" data-enum-short="${escapeHtmlAttr(en.label)}">🏷 ${escapeHtmlAttr(ref)}</button>`;
                    }).join('')}
                   </div>`
                : '';

            if (kind === 'screen') {
                html += `
                    <div class="usim-dm-field"><label>Preset</label><select data-f="type"><option value="basic">basic</option><option value="workspace">workspace</option><option value="modal">modal</option><option value="kiosk">kiosk</option></select></div>
                    <div class="usim-dm-field"><label>Visibility</label><select data-f="visibility"><option value="public">public</option><option value="authenticated">authenticated</option><option value="guest">guest</option></select></div>
                    <label class="usim-dm-check"><input type="checkbox" data-f="request"> Also create UIRequest</label>
                    <label class="usim-dm-check"><input type="checkbox" data-f="i18n" checked> Generate EN/ES lang files</label>
                `;
            } else if (kind === 'crud') {
                const existingModels = Array.isArray(state.models) ? state.models : [];
                const existingModelDatalist = existingModels.length > 0
                    ? `<datalist id="dm-crud-existing-models">${existingModels.map((m) => `<option value="${escapeHtmlAttr(m.ref)}">${escapeHtmlAttr(m.ref)} (${escapeHtmlAttr(m.table)})</option>`).join('')}</datalist>`
                    : '';

                html += `
                    <div class="usim-dm-crud-config-grid">
                        <div class="usim-dm-field">
                            <label>Stack Driver</label>
                            <select data-f="driver">
                                <option value="eloquent">eloquent (Model + Migration + Seeder)</option>
                                <option value="json">json (Mock flat file)</option>
                                <option value="session">session (Mock session)</option>
                                <option value="memory">memory (Mock in-memory)</option>
                            </select>
                        </div>
                        <div class="usim-dm-field">
                            <label>List Presentation</label>
                            <select data-f="list">
                                <option value="panel">panel (Sidebar ItemList)</option>
                                <option value="grid">grid (CardGrid + drill-down)</option>
                                <option value="table">table (Table + drill-down)</option>
                            </select>
                        </div>
                        <div class="usim-dm-field">
                            <label>Existing Model (optional)</label>
                            <input type="text" data-f="model" list="dm-crud-existing-models" placeholder="Leave empty for new stack">
                            ${existingModelDatalist}
                        </div>
                    </div>
                    <div class="usim-dm-folder-warn" id="dm-crud-domain-req-warn" hidden></div>
                    <div class="usim-dm-field-builder" id="dm-crud-fields-builder">
                        <div class="usim-dm-fb-head">
                            <div class="usim-dm-fb-head-left">
                                <label>Fields</label>
                                <span class="usim-dm-fb-count" id="dm-crud-field-count">0</span>
                            </div>
                            <div class="usim-dm-fb-head-actions">
                                <button type="button" id="dm-crud-toggle-raw" class="usim-dm-btn is-compact is-ghost" title="Switch between visual field builder and raw CLI DSL">Raw DSL</button>
                                <button type="button" id="dm-crud-add-field" class="usim-dm-btn is-compact">+ Add Field</button>
                            </div>
                        </div>
                        <div id="dm-crud-visual-wrap">
                            <div class="usim-dm-fb-cols">
                                <span></span>
                                <span>Field Name</span>
                                <span>Type</span>
                                <span>Nullable</span>
                                <span>Options</span>
                                <span></span>
                            </div>
                            <div class="usim-dm-fb-rows" id="dm-crud-field-rows"></div>
                            <div class="usim-dm-fb-dsl-bar">
                                <span class="usim-dm-fb-dsl-label">CLI DSL</span>
                                <code id="dm-crud-dsl-preview">—</code>
                            </div>
                            <div class="usim-dm-folder-warn" id="dm-crud-fb-error" hidden></div>
                        </div>
                        <div id="dm-crud-raw-wrap" hidden>
                            <input type="text" data-f="fields_raw" placeholder="cover:image(16:9)?,sku:string(40):min(3):unique,name:string,active:bool">
                            <div class="usim-dm-field-hint">Advanced CLI syntax: <code>name:string(120):min(3):pattern(^[A-Z0-9-]+$):unique</code>, <code>cover:image(16:9)?</code>, <code>status:enum(MyEnum)</code>, <code>categoryId:one(Catalog/Category)</code>.</div>
                        </div>
                    </div>
                `;
            } else if (kind === 'dto') {
                html += `
                    <div class="usim-dm-field">
                        <label>Fields</label>
                        <input type="text" data-f="fields" value="id:int,name:string">
                        ${enumChipsHtml}
                    </div>
                    <div class="usim-dm-field"><label>Model (optional)</label><input type="text" data-f="model" placeholder="Product"></div>
                `;
            } else if (kind === 'enum') {
                html += `
                    <div class="usim-dm-field">
                        <label>Backing Type</label>
                        <select data-f="backing_type">
                            <option value="string">string (recommended for Select lists)</option>
                            <option value="int">int</option>
                        </select>
                    </div>
                    <div class="usim-dm-enum-cases-wrap">
                        <div class="usim-dm-enum-cases-head">
                            <label>Cases &amp; Select Labels</label>
                            <button type="button" id="dm-enum-add-case" class="usim-dm-btn is-compact">+ Add Case</button>
                        </div>
                        <div class="usim-dm-enum-case-cols">
                            <span>Case (CONST)</span>
                            <span>Value</span>
                            <span>Label (Select)</span>
                            <span></span>
                        </div>
                        <div id="dm-enum-case-grid" class="usim-dm-enum-case-grid"></div>
                        <div class="usim-dm-field-hint">Generates <code>label(): string</code> and <code>static options(): array</code> ready for <code>Select::options()</code> and <code>usim:crud</code> <code>enum(...)</code> fields.</div>
                    </div>
                `;
            } else if (kind === 'request') {
                html += '<label class="usim-dm-check"><input type="checkbox" data-f="i18n"> Generate lang files</label>';
            } else if (kind === 'repository') {
                html += `
                    <div class="usim-dm-field"><label>Driver</label><select data-f="driver"><option value="eloquent">eloquent</option><option value="file">file (json/php)</option><option value="session">session</option><option value="memory">memory</option></select></div>
                    <div class="usim-dm-field"><label>DB Connection (optional, for legacy DBs)</label><input type="text" data-f="connection" placeholder="default"></div>
                `;
            }
            el.scaffoldFields.innerHTML = html;

            const folderSel = el.scaffoldFields.querySelector('[data-f="folder"]');
            const newFolderWrap = el.scaffoldFields.querySelector('#dm-new-folder-inline-wrap');
            const newFolderInput = el.scaffoldFields.querySelector('[data-f="new_folder"]');
            const inlineWarn = el.scaffoldFields.querySelector('#dm-inline-folder-warn');
            const nameInput = el.scaffoldFields.querySelector('[data-f="name"]');
            const driverSel = el.scaffoldFields.querySelector('[data-f="driver"]');
            const previewEl = el.scaffoldFields.querySelector('#dm-artifact-preview');

            if (initialFolder && availableFolders.some((f) => f.name.toLowerCase() === initialFolder.toLowerCase())) {
                const matched = availableFolders.find((f) => f.name.toLowerCase() === initialFolder.toLowerCase());
                folderSel.value = matched.name;
            }

            const getEffectiveFolder = () => {
                if (folderSel.value === '__new__') {
                    return normalizeFolderName(newFolderInput.value) || '';
                }
                return folderSel.value || '';
            };

            const syncPreview = () => {
                const isNew = folderSel.value === '__new__';
                newFolderWrap.hidden = !isNew;
                if (isNew && newFolderInput.value.trim()) {
                    const norm = normalizeFolderName(newFolderInput.value);
                    const sim = norm ? findSimilarFolder(norm, availableFolders) : null;
                    if (!norm) {
                        inlineWarn.textContent = 'Invalid folder name. Use letters/digits (e.g. Catalog or Sales/Orders).';
                        inlineWarn.hidden = false;
                    } else if (sim) {
                        inlineWarn.textContent = sim.kind === 'exact'
                            ? `Folder "${sim.match}" already exists — consider selecting it above.`
                            : `Similar folder "${sim.match}" already exists.`;
                        inlineWarn.hidden = false;
                    } else {
                        inlineWarn.hidden = true;
                    }
                } else {
                    inlineWarn.hidden = true;
                }

                const prev = buildArtifactPreview(kind, getEffectiveFolder(), nameInput.value, {
                    driver: driverSel?.value,
                });
                if (!prev.filePath) {
                    previewEl.innerHTML = 'Target: <strong>—</strong>';
                } else {
                    previewEl.innerHTML = `File: <strong>${escapeHtmlAttr(prev.filePath)}</strong><br>Namespace: <strong>${escapeHtmlAttr(prev.namespace)}</strong>`;
                }
            };

            folderSel.addEventListener('change', () => {
                syncPreview();
                if (folderSel.value === '__new__') {
                    newFolderInput.focus();
                }
            });
            newFolderInput.addEventListener('input', syncPreview);
            nameInput.addEventListener('input', syncPreview);
            driverSel?.addEventListener('change', syncPreview);
            syncPreview();

            // Quick Enum insertion chips for DTO fields
            el.scaffoldFields.querySelectorAll('[data-enum-ref]').forEach((chipBtn) => {
                chipBtn.addEventListener('click', () => {
                    const fieldsInput = el.scaffoldFields.querySelector('[data-f="fields"]');
                    if (!fieldsInput) return;
                    const ref = chipBtn.getAttribute('data-enum-ref') || '';
                    const shortName = chipBtn.getAttribute('data-enum-short') || 'status';
                    const fieldName = shortName
                        .replace(/([a-z0-9])([A-Z])/g, '$1_$2')
                        .toLowerCase();
                    const token = `${fieldName}:enum(${ref})`;
                    const cur = fieldsInput.value.trim();
                    fieldsInput.value = cur ? `${cur},${token}` : token;
                    fieldsInput.focus();
                });
            });

            // Interactive CRUD Visual Field List Builder
            if (kind === 'crud') {
                wireCrudFieldBuilder({
                    appEnums,
                    appModels: Array.isArray(state.models) ? state.models : [],
                    appServices: state.nodes
                        .filter((n) => n && n.type === 'service' && !isVendorNode(n) && !n.is_testing)
                        .sort((a, b) => String(a.label).localeCompare(String(b.label))),
                    folderSel,
                    newFolderInput,
                    nameInput,
                    driverSel,
                    getEffectiveFolder,
                });
            }

            // Interactive Enum Cases builder
            if (kind === 'enum') {
                const grid = el.scaffoldFields.querySelector('#dm-enum-case-grid');
                const addBtn = el.scaffoldFields.querySelector('#dm-enum-add-case');
                const backingSel = el.scaffoldFields.querySelector('[data-f="backing_type"]');

                const addCaseRow = (initial = { name: '', value: '', label: '' }) => {
                    const row = document.createElement('div');
                    row.className = 'usim-dm-enum-case-row';
                    row.innerHTML = `
                        <input type="text" data-case="name" placeholder="DRAFT" value="${escapeHtmlAttr(initial.name)}">
                        <input type="text" data-case="value" placeholder="draft" value="${escapeHtmlAttr(initial.value)}">
                        <input type="text" data-case="label" placeholder="Borrador" value="${escapeHtmlAttr(initial.label)}">
                        <button type="button" class="usim-dm-btn is-compact is-ghost" title="Remove case">✕</button>
                    `;
                    const nameIn = row.querySelector('[data-case="name"]');
                    const valIn = row.querySelector('[data-case="value"]');
                    const lblIn = row.querySelector('[data-case="label"]');
                    const rmBtn = row.querySelector('button');

                    let valueDirty = Boolean(initial.value !== '');
                    let nameDirty = Boolean(initial.name !== '');
                    let labelDirty = Boolean(initial.label !== '');

                    const rowIndex = () => Array.from(grid.children).indexOf(row);

                    nameIn.addEventListener('input', () => {
                        nameDirty = nameIn.value.trim() !== '';
                        const upper = slugifyEnumCase(nameIn.value);
                        if (!valueDirty && upper) {
                            valIn.value = suggestEnumValue(upper, backingSel.value, Math.max(0, rowIndex()));
                        }
                        if (!labelDirty && upper) {
                            lblIn.value = upper.toLowerCase().replace(/_/g, ' ').replace(/\b\w/g, (m) => m.toUpperCase());
                        }
                    });
                    valIn.addEventListener('input', () => {
                        valueDirty = valIn.value.trim() !== '';
                    });
                    lblIn.addEventListener('input', () => {
                        labelDirty = lblIn.value.trim() !== '';
                        const upper = slugifyEnumCase(lblIn.value);
                        if (!nameDirty && upper) {
                            nameIn.value = upper;
                        }
                        if (!valueDirty && upper) {
                            valIn.value = suggestEnumValue(upper, backingSel.value, Math.max(0, rowIndex()));
                        }
                    });
                    rmBtn.addEventListener('click', () => {
                        if (grid.children.length > 1) {
                            row.remove();
                        } else {
                            nameIn.value = '';
                            valIn.value = '';
                            lblIn.value = '';
                            nameDirty = false;
                            valueDirty = false;
                            labelDirty = false;
                        }
                    });

                    row._syncBackingType = (newType, idx) => {
                        if (newType === 'int') {
                            valIn.placeholder = String(idx + 1);
                            if (!/^-?\d+$/.test(valIn.value.trim())) {
                                valIn.value = String(idx + 1);
                            }
                        } else {
                            const upper = slugifyEnumCase(nameIn.value || lblIn.value);
                            valIn.placeholder = upper ? upper.toLowerCase() : 'value';
                            if (/^-?\d+$/.test(valIn.value.trim()) && upper) {
                                valIn.value = upper.toLowerCase();
                            }
                        }
                    };

                    grid.appendChild(row);
                    return row;
                };

                addCaseRow({ name: 'DRAFT', value: 'draft', label: 'Draft' });
                addCaseRow({ name: 'ACTIVE', value: 'active', label: 'Active' });
                addCaseRow({ name: 'ARCHIVED', value: 'archived', label: 'Archived' });

                addBtn.addEventListener('click', () => {
                    const row = addCaseRow({ name: '', value: '', label: '' });
                    row.querySelector('[data-case="label"]')?.focus();
                });

                backingSel.addEventListener('change', () => {
                    Array.from(grid.children).forEach((row, idx) => {
                        row._syncBackingType?.(backingSel.value, idx);
                    });
                });
            }
        }

        el.scaffoldModal.hidden = false;
        const focusTarget = el.scaffoldFields.querySelector('input[data-f="name"], input[data-f="folder_name"], input[data-f="label"], select:not([hidden])');
        focusTarget?.focus();
    }

    async function submitScaffold() {
        const kind = state.activeScaffoldKind;
        if (!kind) return;
        const params = {};
        el.scaffoldFields.querySelectorAll('[data-f]').forEach((input) => {
            const key = input.getAttribute('data-f');
            params[key] = input.type === 'checkbox' ? input.checked : input.value.trim();
        });

        if (kind === 'folder') {
            const normalized = normalizeFolderName(params.folder_name || '');
            if (!normalized) {
                showToast('Please enter a valid folder name (e.g. Catalog or Sales/Orders).', 'error');
                return;
            }
            const already = state.folders.some((f) => f.toLowerCase() === normalized.toLowerCase());
            ensureFolderDeclared(normalized);
            state.activeFolder = normalized;
            renderFoldersList();
            el.scaffoldModal.hidden = true;
            showToast(
                already
                    ? `Selected existing folder "${normalized}".`
                    : `Folder "${normalized}" added and set as active default.`,
                'success',
            );
            return;
        }

        if (kind === 'extend') {
            params.target = params.target_select === '__custom__' ? (params.custom_target || '') : (params.target_select || '');
            delete params.target_select;
            delete params.custom_target;
        }

        if (kind === 'external_store') {
            if (!params.label) {
                showToast('Label is required.', 'error');
                return;
            }
            const slug = (params.connection || params.label).toLowerCase().replace(/[^a-z0-9_]+/g, '_');
            const id = `datastore:manual:${slug}_${Date.now()}`;
            const store = {
                id,
                label: params.label,
                subtitle: params.connection || params.store_kind,
                store_kind: params.store_kind || 'database',
                connection: params.connection || '',
                offline: Boolean(params.offline),
                ephemeral: params.store_kind === 'memory',
                x: COLUMN_X.datastore,
                y: 80 + state.nodes.filter((n) => n.type === 'datastore').length * 130,
            };
            state.manualStores.push(store);
            state.nodes.push({
                id: store.id,
                type: 'datastore',
                label: store.label,
                subtitle: store.subtitle,
                file: '',
                relative_file: 'usim-map.yaml',
                line: 1,
                origin: 'app',
                folder: '',
                group_id: null,
                is_testing: false,
                x: store.x,
                y: store.y,
                manual: true,
                meta: {
                    store_kind: store.store_kind,
                    connection: store.connection,
                    driver: store.store_kind,
                    offline: store.offline,
                    ephemeral: store.ephemeral,
                    tables: [],
                    manual: true,
                },
            });
            el.scaffoldModal.hidden = true;
            markDirty();
            renderGraph();
            showToast(`Added ${store.label}. Save usim-map.yaml to persist.`, 'success');
            return;
        }

        if (kind !== 'extend') {
            let selectedFolder = params.folder || '';
            if (selectedFolder === '__new__') {
                const normalizedNew = normalizeFolderName(params.new_folder || '');
                if (!normalizedNew) {
                    showToast('Please enter a valid new folder name (StudlyCase, e.g. Catalog).', 'error');
                    return;
                }
                selectedFolder = ensureFolderDeclared(normalizedNew);
                state.activeFolder = selectedFolder;
            }
            if (!params.name) {
                showToast('A name is required.', 'error');
                return;
            }
            params.name = composeArtifactName(selectedFolder, params.name);
            delete params.folder;
            delete params.new_folder;
        }

        if (kind === 'crud') {
            const hasModel = Boolean(params.model);
            const hasDomain = params.name.includes('/');
            if (!hasModel && !hasDomain) {
                showToast('Please select or create a Folder / Domain when scaffolding a new CRUD stack.', 'error');
                el.scaffoldFields.querySelector('[data-f="folder"]')?.focus();
                return;
            }

            const builderEl = el.scaffoldFields.querySelector('#dm-crud-fields-builder');
            const isRawMode = builderEl?.dataset.mode === 'raw';
            if (isRawMode) {
                params.fields = String(params.fields_raw || '').trim();
            } else if (typeof builderEl?._collectResult === 'function') {
                const collected = builderEl._collectResult();
                if (collected.errors.length > 0) {
                    showToast(collected.errors[0], 'error');
                    return;
                }
                if (!hasModel && !collected.spec) {
                    showToast('Add at least one field to scaffold the CRUD stack.', 'error');
                    return;
                }
                params.fields = collected.spec;
            }
            delete params.fields_raw;
        }

        if (kind === 'enum') {
            const caseRows = [];
            el.scaffoldFields.querySelectorAll('.usim-dm-enum-case-row').forEach((row) => {
                const cName = row.querySelector('[data-case="name"]')?.value.trim() || '';
                const cVal = row.querySelector('[data-case="value"]')?.value.trim() || '';
                const cLbl = row.querySelector('[data-case="label"]')?.value.trim() || '';
                if (cName || cVal || cLbl) {
                    caseRows.push({ name: cName, value: cVal, label: cLbl });
                }
            });
            if (caseRows.length === 0) {
                showToast('Add at least one enum case.', 'error');
                return;
            }
            params.cases = caseRows;
        }

        const prevNodeIds = new Set(state.nodes.map((n) => n.id));
        el.scaffoldSubmit.disabled = true;
        try {
            await flushPendingSave();
            const data = await apiFetch('/scaffold', {
                method: 'POST',
                body: JSON.stringify({ kind, params }),
            });
            el.scaffoldModal.hidden = true;
            applyGraphData(data.graph, true);
            const createdNode = state.nodes.find((n) => !prevNodeIds.has(n.id) && !isVendorNode(n));
            if (createdNode) {
                state.selectedNodeId = createdNode.id;
                state.selectedGroupId = null;
                state.selectedEdgeId = null;
                renderGraph();
                renderInspector();
            }
            showToast(data.message || `Created ${kind}.`, 'success');
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            el.scaffoldSubmit.disabled = false;
        }
    }

    // ─── Pan & Zoom Stage Wiring ─────────────────────────────────────────────
    let panState = null;
    const PAN_DRAG_THRESHOLD = 4;
    el.stage.addEventListener('pointerdown', (e) => {
        if (e.button !== 0 && e.button !== 1) return;
        if (
            e.target.closest('.usim-dm-slice-banner')
            || e.target.closest('.usim-dm-arch-bar')
            || e.target.closest('.usim-dm-lane-header')
            || e.target.closest('button, select, input, a')
        ) return;

        const isStructured = state.perspective !== 'free';
        const overInteractiveItem = Boolean(
            e.target.closest('.usim-dm-node, .usim-dm-edge-group, .usim-dm-group-tab')
        );

        // In Free mode (or Connect mode), left-clicks over cards/edges/tabs belong to drag/connect handlers.
        // Middle-mouse always pans anywhere on the stage.
        if (e.button === 0 && overInteractiveItem && (!isStructured || state.tool === 'connect')) {
            return;
        }

        if (e.button === 1) {
            e.preventDefault();
        }

        panState = {
            pointerId: e.pointerId,
            button: e.button,
            startX: e.clientX,
            startY: e.clientY,
            origX: state.viewport.x,
            origY: state.viewport.y,
            moved: false,
            onBackground: !overInteractiveItem,
        };
    });
    el.stage.addEventListener('pointermove', (e) => {
        if (!panState || e.pointerId !== panState.pointerId) return;
        const dx = e.clientX - panState.startX;
        const dy = e.clientY - panState.startY;
        if (!panState.moved && Math.hypot(dx, dy) > PAN_DRAG_THRESHOLD) {
            panState.moved = true;
            suppressNextClick = true;
            try { el.stage.setPointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            el.stage.classList.add('is-panning');
        }
        if (panState.moved) {
            state.viewport.x = panState.origX + dx;
            state.viewport.y = panState.origY + dy;
            applyViewportTransform();
        }
    });
    const endPan = (e) => {
        if (!panState || e.pointerId !== panState.pointerId) return;
        const finished = panState;
        panState = null;

        if (finished.moved) {
            try { el.stage.releasePointerCapture(e.pointerId); } catch (_err) { /* ignore */ }
            el.stage.classList.remove('is-panning');
            if (state.perspective === 'free') {
                state.freeViewport = { ...state.viewport };
                markDirty();
            }
            setTimeout(() => { suppressNextClick = false; }, 0);
            return;
        }

        // Only clear selection on a genuine click (no drag) on empty canvas background.
        if (
            e.type === 'pointerup'
            && finished.button === 0
            && finished.onBackground
            && (state.selectedNodeId || state.selectedGroupId || state.selectedEdgeId)
        ) {
            state.selectedNodeId = null;
            state.selectedGroupId = null;
            state.selectedEdgeId = null;
            renderGraph();
            renderInspector();
        }
    };
    el.stage.addEventListener('pointerup', endPan);
    el.stage.addEventListener('pointercancel', endPan);

    el.stage.addEventListener('wheel', (e) => {
        e.preventDefault();
        const rect = el.stage.getBoundingClientRect();
        const mouseX = e.clientX - rect.left;
        const mouseY = e.clientY - rect.top;
        const factor = e.deltaY < 0 ? 1.1 : 0.9;
        const nextZoom = Math.max(0.25, Math.min(2.2, state.viewport.zoom * factor));
        const ratio = nextZoom / state.viewport.zoom;
        state.viewport.x = mouseX - (mouseX - state.viewport.x) * ratio;
        state.viewport.y = mouseY - (mouseY - state.viewport.y) * ratio;
        state.viewport.zoom = nextZoom;
        applyViewportTransform();
        if (state.perspective === 'free') {
            state.freeViewport = { ...state.viewport };
            markDirty();
        }
    }, { passive: false });

    // ─── Toolbar & Modal Wiring ──────────────────────────────────────────────
    el.search.addEventListener('input', () => { state.search = el.search.value; renderGraph(); });
    el.filters.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-layer]');
        if (!btn) return;
        const layer = btn.getAttribute('data-layer');
        if (state.activeLayers.has(layer)) {
            state.activeLayers.delete(layer);
            btn.classList.remove('is-active');
        } else {
            state.activeLayers.add(layer);
            btn.classList.add('is-active');
        }
        renderGraph();
    });
    el.perspectiveMode?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-perspective]');
        if (!btn) return;
        const next = btn.getAttribute('data-perspective');
        if (!['layered', 'flow', 'slice', 'classes', 'data_model', 'free'].includes(next)) return;
        if (next === 'data_model' || state.perspective === 'data_model') {
            state.selectedNodeId = null;
            state.selectedEdgeId = null;
            state.selectedGroupId = null;
        }
        state.perspective = next;
        writeStoredPerspective(next);
        if (next === 'slice') {
            ensureValidSliceTarget();
        }
        syncViewControls();
        renderGraph();
        renderInspector();
        if (next === 'free' && state.hasSavedMap && state.freeViewport) {
            state.viewport = { ...state.freeViewport };
            applyViewportTransform();
        } else {
            fitToView();
            if (next === 'free') {
                state.freeViewport = { ...state.viewport };
            }
        }
    });
    el.vendorMode?.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-vendor-mode]');
        if (!btn) return;
        state.view.vendor_mode = btn.getAttribute('data-vendor-mode');
        if (state.selectedNodeId) {
            const sel = state.nodes.find((n) => n.id === state.selectedNodeId);
            if (!sel || isNodeHiddenByVendorMode(sel, state.nodes, state.edges, state.view.vendor_mode, state.view.show_testing)) {
                state.selectedNodeId = null;
            }
        }
        if (state.perspective === 'slice') {
            ensureValidSliceTarget();
        }
        syncViewControls();
        markDirty();
        renderGraph();
        renderInspector();
        if (state.perspective === 'slice') {
            fitToView();
        }
    });
    el.toggleFolders?.addEventListener('click', () => {
        state.view.group_by_folder = !state.view.group_by_folder;
        if (!state.view.group_by_folder) state.selectedGroupId = null;
        syncViewControls();
        markDirty();
        renderGraph();
        renderInspector();
    });
    el.collapseAll?.addEventListener('click', () => setAllGroupsCollapsed(true));
    el.expandAll?.addEventListener('click', () => setAllGroupsCollapsed(false));
    el.toggleTesting?.addEventListener('click', () => {
        state.view.show_testing = !state.view.show_testing;
        if (state.selectedNodeId) {
            const sel = state.nodes.find((n) => n.id === state.selectedNodeId);
            if (!sel || isNodeHiddenByVendorMode(sel, state.nodes, state.edges, state.view.vendor_mode, state.view.show_testing)) {
                state.selectedNodeId = null;
            }
        }
        if (state.perspective === 'slice') {
            ensureValidSliceTarget();
        }
        syncViewControls();
        renderFoldersList();
        markDirty();
        renderGraph();
        renderInspector();
        if (state.perspective === 'slice') {
            fitToView();
        }
    });
    el.toggleSpotlight?.addEventListener('click', () => {
        state.view.spotlight = !state.view.spotlight;
        syncViewControls();
        markDirty();
        renderGraph();
    });
    el.toggleSnap?.addEventListener('click', () => {
        state.snapToGrid = !state.snapToGrid;
        writeStoredSnapToGrid(state.snapToGrid);
        syncViewControls();
    });

    el.zoomIn.addEventListener('click', () => {
        state.viewport.zoom = Math.min(2.2, state.viewport.zoom * 1.15);
        applyViewportTransform();
        if (state.perspective === 'free') {
            state.freeViewport = { ...state.viewport };
            markDirty();
        }
    });
    el.zoomOut.addEventListener('click', () => {
        state.viewport.zoom = Math.max(0.25, state.viewport.zoom / 1.15);
        applyViewportTransform();
        if (state.perspective === 'free') {
            state.freeViewport = { ...state.viewport };
            markDirty();
        }
    });
    el.fitBtn.addEventListener('click', () => {
        fitToView();
        if (state.perspective === 'free') {
            state.freeViewport = { ...state.viewport };
            markDirty();
        }
    });
    el.autoLayoutBtn.addEventListener('click', () => {
        if (state.perspective === 'free') {
            runFolderAutoLayout();
            markDirty();
        } else {
            state.collapsedLanes = {};
            state.groups = {};
        }
        renderGraph();
        fitToView();
    });
    el.themeToggle.addEventListener('click', () => {
        const html = document.documentElement;
        const next = html.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
        html.setAttribute('data-theme', next);
        el.themeToggle.textContent = next === 'light' ? '☀️' : '🌙';
    });
    el.refreshBtn.addEventListener('click', async () => {
        await flushPendingSave();
        loadGraph(true).catch((err) => showToast(err.message, 'error'));
    });
    el.saveBtn.addEventListener('click', () => saveMapLayout());
    el.toolSelect.addEventListener('click', () => setTool('select'));
    el.toolConnect.addEventListener('click', () => setTool('connect'));
    el.newFolderBtn?.addEventListener('click', () => openScaffoldModal('folder'));
    document.querySelectorAll('[data-create]').forEach((btn) => {
        btn.addEventListener('click', () => openScaffoldModal(btn.getAttribute('data-create')));
    });

    el.designerBack.addEventListener('click', async () => {
        el.designerModal.hidden = true;
        el.designerFrame.src = 'about:blank';
        await flushPendingSave();
        loadGraph(true).catch(() => {});
    });
    el.scaffoldClose.addEventListener('click', () => { el.scaffoldModal.hidden = true; });
    el.scaffoldCancel.addEventListener('click', () => { el.scaffoldModal.hidden = true; });
    el.scaffoldSubmit.addEventListener('click', () => submitScaffold());

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !el.scaffoldModal.hidden) {
            el.scaffoldModal.hidden = true;
        } else if (e.key === 'Escape' && state.tool === 'connect') {
            setTool('select');
        } else if (e.key === 'Escape' && (state.selectedNodeId || state.selectedGroupId || state.selectedEdgeId)) {
            state.selectedNodeId = null;
            state.selectedGroupId = null;
            state.selectedEdgeId = null;
            renderGraph();
            renderInspector();
        } else if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            if (!el.saveBtn.disabled) saveMapLayout();
        }
    });

    function wirePanelResizers() {
        const workspace = document.querySelector('.usim-dm-workspace');
        if (!workspace) return;

        const configs = [
            { id: 'dm-resize-left', side: 'left', cssVar: '--usim-dm-left-w', key: 'usim_dm_left_w', defaultW: 205 },
            { id: 'dm-resize-right', side: 'right', cssVar: '--usim-dm-right-w', key: 'usim_dm_right_w', defaultW: 310 },
        ];
        const minW = 180;
        const maxW = 540;

        const clamp = (px) => {
            const vwMax = globalScope.innerWidth > 0 ? Math.max(minW, globalScope.innerWidth - 360) : maxW;
            return Math.min(Math.min(maxW, vwMax), Math.max(minW, Math.round(px)));
        };

        const readWidth = (key) => {
            try {
                const raw = globalScope.localStorage?.getItem(key);
                if (raw === null || raw === undefined) return null;
                const num = Number(raw);
                return Number.isFinite(num) ? num : null;
            } catch (_err) {
                return null;
            }
        };

        const writeWidth = (key, val) => {
            try {
                globalScope.localStorage?.setItem(key, String(Math.round(val)));
            } catch (_err) { /* ignore */ }
        };

        const removeWidth = (key) => {
            try {
                globalScope.localStorage?.removeItem(key);
            } catch (_err) { /* ignore */ }
        };

        configs.forEach(({ id, side, cssVar, key, defaultW }) => {
            const saved = readWidth(key);
            if (saved !== null) {
                workspace.style.setProperty(cssVar, `${clamp(saved)}px`);
            }

            const handle = document.getElementById(id);
            if (!handle) return;

            const panel = workspace.querySelector(side === 'left' ? '.usim-dm-left' : '.usim-dm-right');
            let drag = null;
            let lastW = null;

            handle.addEventListener('pointerdown', (e) => {
                e.preventDefault();
                handle.setPointerCapture?.(e.pointerId);
                const startW = panel ? panel.getBoundingClientRect().width : defaultW;
                drag = { pointerId: e.pointerId, startX: e.clientX, startW };
                lastW = startW;
                handle.classList.add('is-dragging');
                document.body.classList.add('usim-dm-resizing');
            });

            handle.addEventListener('pointermove', (e) => {
                if (!drag || e.pointerId !== drag.pointerId) return;
                const delta = side === 'left' ? (e.clientX - drag.startX) : (drag.startX - e.clientX);
                lastW = clamp(drag.startW + delta);
                workspace.style.setProperty(cssVar, `${lastW}px`);
            });

            const finish = (e) => {
                if (!drag || e.pointerId !== drag.pointerId) return;
                try {
                    handle.releasePointerCapture?.(e.pointerId);
                } catch (_err) { /* ignore */ }
                drag = null;
                handle.classList.remove('is-dragging');
                document.body.classList.remove('usim-dm-resizing');
                if (lastW !== null) {
                    writeWidth(key, lastW);
                }
            };

            handle.addEventListener('pointerup', finish);
            handle.addEventListener('pointercancel', finish);
            handle.addEventListener('dblclick', () => {
                workspace.style.setProperty(cssVar, `${defaultW}px`);
                removeWidth(key);
            });
        });
    }

    globalScope.addEventListener('message', (event) => {
        if (event.origin !== globalScope.location.origin) return;
        const msg = event.data;
        if (!msg || typeof msg !== 'object' || msg.type !== 'usim:open-editor-url') return;
        if (typeof msg.url === 'string' && parseSafeEditorScheme(msg.url)) {
            launchEditorUrl(msg.url);
        }
    });

    globalScope.addEventListener('beforeunload', (e) => {
        if (state.dirty || state.isSaving || autoSaveTimer !== null) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    wirePanelResizers();
    loadGraph(false).catch((err) => showToast(err.message, 'error'));
})(window);
