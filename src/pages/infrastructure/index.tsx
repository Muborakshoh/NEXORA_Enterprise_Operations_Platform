/** Infrastructure: a register of servers and services, and the alerts about them. */

import { ResourcePage, options, type ResourceConfig } from '../../shared/components/records';
import { byName, Facts, Primary, Status } from '../../shared/components/records/common';
import { formatDateTime, formatNumber, humanize } from '../../shared/format';
import { resourceApi } from '../../core/api/resources';
import type { InfrastructureAlert, Server, Service } from '../../core/types/business';

const SERVER_STATUSES = options('online', 'offline', 'warning', 'maintenance');
const PROVIDERS = [
  { value: 'aws', label: 'AWS' }, { value: 'gcp', label: 'Google Cloud' }, { value: 'azure', label: 'Azure' },
  { value: 'digitalocean', label: 'DigitalOcean' }, { value: 'hetzner', label: 'Hetzner' },
  { value: 'on_premise', label: 'On premise' }, { value: 'other', label: 'Other' },
];
const MANUAL = 'Set by hand: the platform does not check it. A problem opens an alert, and its end closes it.';

const servers: ResourceConfig<Server> = {
  path: '/servers',
  listKey: 'servers',
  title: 'Servers',
  singular: 'Server',
  description: 'Machines and their status, kept by hand',
  manage: 'infrastructure.manage',
  filters: [
    { name: 'status', label: 'Status', options: SERVER_STATUSES },
    { name: 'provider', label: 'Provider', options: PROVIDERS },
  ],
  columns: [
    { header: 'Server', render: (row) => <Primary note={row.hostname}>{row.name}</Primary> },
    { header: 'Address', render: (row) => <span className="font-mono text-xs">{row.ip_address}</span> },
    { header: 'System', render: (row) => `${row.os} ${row.os_version}` },
    { header: 'Provider', render: (row) => <Primary note={row.region}>{PROVIDERS.find((p) => p.value === row.provider)?.label ?? row.provider}</Primary> },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    { header: 'Services', isNumber: true, render: (row) => row.services_count },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'hostname', label: 'Hostname', required: true },
    { name: 'ip_address', label: 'IP address', required: true },
    { name: 'os', label: 'Operating system', required: true },
    { name: 'os_version', label: 'Version', required: true },
    { name: 'provider', label: 'Provider', type: 'select', options: PROVIDERS, required: true, initial: 'on_premise' },
    { name: 'region', label: 'Region' },
    { name: 'status', label: 'Status', type: 'select', options: SERVER_STATUSES, required: true, initial: 'online', help: MANUAL },
    { name: 'specs.cpu_cores', label: 'CPU cores', type: 'number', step: '1', required: true },
    { name: 'specs.ram_gb', label: 'Memory, GB', type: 'number', required: true },
    { name: 'specs.disk_gb', label: 'Disk, GB', type: 'number', required: true },
  ],
  details: (row) => (
    <div className="space-y-6">
      <Facts rows={[
        ['Name', row.name], ['Hostname', row.hostname], ['IP address', row.ip_address], ['System', `${row.os} ${row.os_version}`],
        ['Status', <Status key="s" value={row.status} />], ['CPU cores', row.specs?.cpu_cores], ['Memory', `${formatNumber(row.specs?.ram_gb)} GB`], ['Disk', `${formatNumber(row.specs?.disk_gb)} GB`],
      ]} />
      {!!row.services?.length && (
        <Facts rows={row.services.map((service) => [service.name, <Status key="s" value={service.status} />])} />
      )}
    </div>
  ),
};

const SERVICE_TYPES = options('web', 'database', 'cache', 'queue', 'storage', 'monitoring', 'custom');
const SERVICE_STATUSES = options('running', 'stopped', 'error', 'unknown');

const services: ResourceConfig<Service> = {
  path: '/services',
  listKey: 'services',
  title: 'Services',
  singular: 'Service',
  description: 'What runs on the servers, kept by hand',
  manage: 'infrastructure.manage',
  filters: [
    { name: 'status', label: 'Status', options: SERVICE_STATUSES },
    { name: 'type', label: 'Type', options: SERVICE_TYPES },
  ],
  columns: [
    { header: 'Service', render: (row) => <Primary note={row.version}>{row.name}</Primary> },
    { header: 'Server', render: (row) => row.server?.name ?? '—' },
    { header: 'Type', render: (row) => humanize(row.type) },
    { header: 'Port', render: (row) => row.port ?? '—' },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
  ],
  fields: [
    { name: 'name', label: 'Name', required: true },
    { name: 'server_id', label: 'Server', type: 'reference', reference: byName('/servers', 'servers', 'server.name'), required: true },
    { name: 'type', label: 'Type', type: 'select', options: SERVICE_TYPES, required: true, initial: 'web' },
    { name: 'status', label: 'Status', type: 'select', options: SERVICE_STATUSES, required: true, initial: 'unknown', help: MANUAL },
    { name: 'port', label: 'Port', type: 'number', step: '1' },
    { name: 'version', label: 'Version' },
    { name: 'health_check_url', label: 'Health check address', type: 'url', placeholder: 'https://', help: 'For your notes; the platform does not call it.' },
    { name: 'description', label: 'Description', type: 'textarea' },
  ],
};

const alertsApi = resourceApi('/infrastructure-alerts', 'alerts');

const alerts: ResourceConfig<InfrastructureAlert> = {
  path: '/infrastructure-alerts',
  listKey: 'alerts',
  title: 'Alerts',
  singular: 'Alert',
  description: 'Opened when a server or a service has a problem',
  manage: 'infrastructure.manage',
  filters: [
    { name: 'status', label: 'Status', options: options('active', 'acknowledged', 'resolved') },
    { name: 'severity', label: 'Severity', options: options('info', 'warning', 'critical') },
  ],
  columns: [
    { header: 'Alert', render: (row) => <Primary note={row.description}>{row.title}</Primary> },
    { header: 'About', render: (row) => <Primary note={humanize(row.resource_type)}>{row.resource_name ?? '—'}</Primary> },
    { header: 'Severity', render: (row) => <Status value={row.severity} /> },
    { header: 'Status', render: (row) => <Status value={row.status} /> },
    { header: 'Since', render: (row) => formatDateTime(row.created_at) },
  ],
  remove: false,
  actions: [
    { label: 'Acknowledge', visible: (row) => row.status === 'active', run: (row) => alertsApi.run(row.id, 'acknowledge') },
    { label: 'Resolve', visible: (row) => row.status !== 'resolved', run: (row) => alertsApi.run(row.id, 'resolve') },
  ],
};

export const ServersPage = () => <ResourcePage config={servers} />;
export const ServicesPage = () => <ResourcePage config={services} />;
export const AlertsPage = () => <ResourcePage config={alerts} />;
