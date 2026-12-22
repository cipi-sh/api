<?php

namespace CipiApi\Services;

/**
 * Whether the panel may run the commands that give access to the server
 * itself (`cipi api access-commands`, Cipi ≥ 6.1.0): an SSH key of the cipi
 * user, an app sent to another server, a mesh network, a backup destination,
 * the backup key.
 *
 * Read from the file the core keeps — "on", "on kept" (the update found a
 * panel here and nobody has chosen yet) or "off" — the way the IP whitelist
 * is: nothing runs. The API never changes it. The lock is the core's: with it
 * off those commands are not in the sudoers, and refuse the panel themselves.
 * This is what lets the API say so in words, with the command to run on the
 * server, instead of passing on sudo's refusal.
 */
class CipiPanelAccessService
{
    public const MIN_CIPI = '6.1.0';

    public const FILE = '/etc/cipi/panel-access';

    /** What a route does => the command to run on the server instead. */
    public const COMMANDS = [
        'ssh-add' => "sudo cipi ssh add '<public key>'",
        'sync-trust' => "sudo cipi sync trust --key='<public key>'",
        'sync-push' => 'sudo cipi sync push <app> --host=<target> --import',
        'mesh-join' => 'sudo cipi zt tailscale enable --auth-key=<key>',
        'mesh-ssh' => 'sudo cipi zt tailscale ssh enable',
        'backup-destination' => 'sudo cipi backup destination add|edit|remove <name>',
        'backup-key' => 'sudo cipi backup key show',
    ];

    public function __construct(
        protected CipiVersionService $version,
    ) {}

    /**
     * `supported`: the core has the switch. On an older one `enabled` is true
     * — the commands work there as they always did. `chosen`: somebody said
     * on or off; false after the update, until they do.
     *
     * @return array{supported: bool, enabled: bool, chosen: bool, change: string}
     */
    public function state(): array
    {
        $change = 'sudo cipi api access-commands on|off';
        if (! $this->version->atLeast(self::MIN_CIPI)) {
            return ['supported' => false, 'enabled' => true, 'chosen' => true, 'change' => $change];
        }
        // As the core reads it: missing, empty or anything else is off.
        $words = preg_split('/\s+/', trim(explode("\n", (string) $this->read(), 2)[0])) ?: [];
        $enabled = ($words[0] ?? '') === 'on';

        return ['supported' => true, 'enabled' => $enabled, 'chosen' => ! ($enabled && ($words[1] ?? '') === 'kept'), 'change' => $change];
    }

    public function allowed(): bool
    {
        return $this->state()['enabled'];
    }

    protected function read(): string|false
    {
        return @file_get_contents((string) config('cipi.panel_access_file', self::FILE));
    }
}
