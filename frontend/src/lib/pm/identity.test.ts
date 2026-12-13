import { describe, expect, it } from 'vitest';
import { projectIdentity } from './identity';

describe('business identity is read from the linked CRM account', () => {
  it('uses the customer name and logo attached by the API (single source of truth)', () => {
    const identity = projectIdentity({
      name: 'Project Alpha',
      customer: { id: 12, name: 'Blue Cafe', logo_url: 'https://cdn.example.com/logo.png' },
    });
    expect(identity.businessName).toBe('Blue Cafe');
    expect(identity.logoUrl).toBe('https://cdn.example.com/logo.png');
    expect(identity.projectName).toBe('Project Alpha');
  });

  it('reflects a customer rename/re-logo immediately (no local copy)', () => {
    const before = projectIdentity({ name: 'P', customer: { name: 'Old Name', logo_url: 'a.png' } });
    const after = projectIdentity({ name: 'P', customer: { name: 'New Name', logo_url: 'b.png' } });
    expect(before.businessName).toBe('Old Name');
    expect(after.businessName).toBe('New Name');
    expect(after.logoUrl).toBe('b.png');
  });

  it('falls back to the project name and a null logo when no customer is linked', () => {
    const identity = projectIdentity({ name: 'Solo Project', customer: null });
    expect(identity.businessName).toBe('Solo Project');
    expect(identity.logoUrl).toBeNull();

    const missing = projectIdentity({ name: null, customer: undefined });
    expect(missing.businessName).toBe('');
    expect(missing.logoUrl).toBeNull();
    // never invents a placeholder logo
    expect(missing.logoUrl).toBeNull();
  });

  it('trims whitespace and treats empty strings as missing', () => {
    const identity = projectIdentity({
      name: '  P  ',
      customer: { name: '  Acme  ', logo_url: '   ' },
    });
    expect(identity.businessName).toBe('Acme');
    expect(identity.logoUrl).toBeNull();
  });

  it('handles null/undefined payloads safely', () => {
    expect(projectIdentity(null).businessName).toBe('');
    expect(projectIdentity(undefined).logoUrl).toBeNull();
  });
});
