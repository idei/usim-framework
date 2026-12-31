import assert from 'node:assert/strict';
import test from 'node:test';
import '../../packages/idei/usim/resources/assets/js/install-studio.js';

const Model = globalThis.UsimInstallStudioModel;

test('applies all 4 archetype presets cleanly and generates accurate CLI commands', () => {
    const simple = Model.applyPreset({}, 'simple');
    assert.equal(simple.unit_mode, 'none');
    assert.equal(simple.registration_approval, false);
    assert.equal(simple.devices_enabled, false);
    assert.equal(simple.username_enabled, false);
    assert.deepEqual(Object.keys(simple.roles), ['root', 'admin', 'developer', 'user']);
    assert.match(Model.buildCliCommand(simple), /--user-mode=none --without-approval --without-devices/);

    const collab = Model.applyPreset(simple, 'collaborative');
    assert.equal(collab.unit_mode, 'collaborative');
    assert.equal(collab.username_enabled, true);
    assert.equal(collab.invitations_enabled, true);
    assert.match(Model.buildCliCommand(collab), /--user-mode=collaborative .* --with-username --membership-policy=invitation/);

    const inst = Model.applyPreset(simple, 'institutional');
    assert.equal(inst.unit_mode, 'institutional');
    assert.equal(inst.registration_approval, true);
    assert.ok(inst.roles.registered);

    const iot = Model.applyPreset(simple, 'iot_assistive');
    assert.equal(iot.devices_enabled, true);
    assert.equal(iot.device_api_keys_enabled, true);
    assert.equal(iot.personal_devices_enabled, true);
    assert.ok(iot.roles.smart_tv);
    assert.ok(iot.roles.sensor);
});

test('shows Registered actor only when registration approval is enabled and Personal Device only when enabled', () => {
    const simple = Model.applyPreset({}, 'simple');
    const simpleDiagram = Model.buildDiagram(simple);
    assert.equal(simpleDiagram.actors.some((a) => a.name === 'registered'), false);
    assert.equal(simpleDiagram.use_cases.some((u) => u.id === 'uc:waiting_approval'), false);
    assert.equal(simpleDiagram.devices.length, 0);

    const inst = Model.applyPreset({}, 'institutional');
    const instDiagram = Model.buildDiagram(inst);
    assert.equal(instDiagram.actors.some((a) => a.name === 'registered'), true);
    assert.equal(instDiagram.use_cases.some((u) => u.id === 'uc:waiting_approval'), true);

    const iot = Model.applyPreset({}, 'iot_assistive');
    const iotDiagram = Model.buildDiagram(iot);
    assert.equal(iotDiagram.devices.some((d) => d.name === 'personal_device'), true);
    assert.equal(
        iotDiagram.links.some((l) => l.from === 'actor:user' && l.to === 'device:personal_device' && l.kind === 'delegates'),
        true
    );

    const noPersonal = { ...iot, personal_devices_enabled: false };
    assert.equal(Model.buildDiagram(noPersonal).devices.some((d) => d.name === 'personal_device'), false);
});

test('supports palette actions: custom actor, custom IoT device, custom use case, link toggling, and delete', () => {
    let plan = Model.applyPreset({}, 'simple');

    plan = Model.addCustomActor(plan, 'Editor', false);
    assert.ok(plan.roles.editor);
    assert.ok(plan.permissions['editor.access']);

    plan = Model.addCustomActor(plan, 'plc node', true);
    assert.ok(plan.roles.plc_node);
    assert.equal(plan.roles.plc_node.guard_name, 'device');
    assert.equal(plan.devices_enabled, true);

    plan = Model.addCustomUseCase(plan, 'reports.export');
    assert.ok(plan.permissions['reports.export']);

    plan = Model.togglePermissionLink(plan, 'editor', 'reports.export');
    assert.ok(plan.roles.editor.permissions.includes('reports.export'));

    const diagram = Model.buildDiagram(plan);
    assert.ok(diagram.links.some((l) => l.from === 'actor:editor' && l.to === 'uc:reports.export'));
    assert.ok(diagram.devices.some((d) => d.name === 'plc_node'));
    assert.match(Model.buildCliCommand(plan), /--roles=".*editor:.*reports\.export/);

    // Built-in roles cannot be deleted; custom roles can
    plan = Model.removeCustomRole(plan, 'root');
    assert.ok(plan.roles.root);
    plan = Model.removeCustomRole(plan, 'developer');
    assert.ok(plan.roles.developer);

    plan = Model.removeCustomRole(plan, 'editor');
    assert.equal(plan.roles.editor, undefined);
});
