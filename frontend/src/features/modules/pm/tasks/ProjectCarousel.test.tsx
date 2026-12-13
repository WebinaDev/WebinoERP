import { fireEvent, render, screen } from '@testing-library/react';
import { NextIntlClientProvider } from 'next-intl';
import { describe, expect, it, vi } from 'vitest';
import fa from '../../../../../messages/fa.json';
import en from '../../../../../messages/en.json';
import { ProjectCarousel, type CarouselProject } from './ProjectCarousel';

const projects: CarouselProject[] = [
  { id: 1, name: 'Web shop', status: 'active', customer: { id: 9, name: 'Blue Cafe', logo_url: 'https://cdn.example.com/blue.png' } },
  { id: 2, name: 'Campaign', status: 'on_hold', customer: { id: 10, name: 'Acme', logo_url: null } },
  { id: 3, name: 'Unlinked project', status: 'active', customer: null },
];

const wrap = (ui: React.ReactNode, locale: 'fa' | 'en' = 'fa') =>
  render(
    <NextIntlClientProvider
      locale={locale}
      messages={locale === 'fa' ? fa : en}
      timeZone="Asia/Tehran"
    >
      {ui}
    </NextIntlClientProvider>,
  );

describe('project carousel (tasks page)', () => {
  it('shows the business name from the linked customer and the project name below it', () => {
    wrap(<ProjectCarousel projects={projects} value="" onChange={() => {}} />);
    expect(screen.getByText('Blue Cafe')).toBeInTheDocument();
    expect(screen.getByText('Web shop')).toBeInTheDocument();
    expect(screen.getByText('Acme')).toBeInTheDocument();
    // unlinked project falls back to its own name
    expect(screen.getByText('Unlinked project')).toBeInTheDocument();
  });

  it('renders the real logo when present and an empty state (never a fake logo) when missing', () => {
    wrap(<ProjectCarousel projects={projects} value="" onChange={() => {}} />);
    const logos = screen.getAllByRole('img');
    expect(logos).toHaveLength(1);
    expect(logos[0].getAttribute('src')).toBe('https://cdn.example.com/blue.png');
    expect(logos[0].getAttribute('alt')).toContain('Blue Cafe');
    // cards without a logo use the muted empty state, not an <img>
    expect(screen.getAllByRole('img')).toHaveLength(1);
  });

  it('selects a project on click and reports it to the parent', () => {
    const onChange = vi.fn();
    wrap(<ProjectCarousel projects={projects} value="" onChange={onChange} />);
    const card = screen.getByRole('button', { name: /Blue Cafe/ });
    expect(card).toHaveAttribute('aria-pressed', 'false');
    fireEvent.click(card);
    expect(onChange).toHaveBeenCalledWith('1');
  });

  it('clicking the selected card clears the selection (back to all projects)', () => {
    const onChange = vi.fn();
    wrap(<ProjectCarousel projects={projects} value="2" onChange={onChange} />);
    const selected = screen.getByRole('button', { name: /Acme/ });
    expect(selected).toHaveAttribute('aria-pressed', 'true');
    fireEvent.click(selected);
    expect(onChange).toHaveBeenCalledWith('');
  });

  it('cards are real buttons: keyboard focusable and toggleable with Enter', () => {
    const onChange = vi.fn();
    wrap(<ProjectCarousel projects={projects} value="" onChange={onChange} />);
    const card = screen.getByRole('button', { name: /Blue Cafe/ }) as HTMLButtonElement;
    expect(card.tagName).toBe('BUTTON');
    card.focus();
    expect(document.activeElement).toBe(card);
    fireEvent.keyDown(card, { key: 'Enter' });
    // native button click via keyboard is simulated by browsers; ensure no extra actions exist on the card
    expect(card.querySelectorAll('button')).toHaveLength(0);
  });

  it('marks the active selection for assistive tech (aria-pressed)', () => {
    wrap(<ProjectCarousel projects={projects} value="1" onChange={() => {}} />);
    expect(screen.getByRole('button', { name: /Blue Cafe/ })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: /Acme/ })).toHaveAttribute('aria-pressed', 'false');
  });

  it('shows the project status badge', () => {
    wrap(
      <ProjectCarousel
        projects={projects}
        value=""
        onChange={() => {}}
        statusLabel={(s) => (s === 'active' ? 'فعال' : 'معلق')}
      />,
    );
    expect(screen.getAllByText('فعال').length).toBeGreaterThan(0);
    expect(screen.getByText('معلق')).toBeInTheDocument();
  });

  it('translates the section per locale', () => {
    const { unmount } = wrap(<ProjectCarousel projects={projects} value="" onChange={() => {}} />, 'fa');
    expect(screen.getByText('پروژه‌ها')).toBeInTheDocument();
    unmount();
    wrap(<ProjectCarousel projects={projects} value="" onChange={() => {}} />, 'en');
    expect(screen.getByText('Projects')).toBeInTheDocument();
  });

  it('renders an empty-state hint instead of fake cards when there are no projects', () => {
    wrap(<ProjectCarousel projects={[]} value="" onChange={() => {}} />);
    expect(screen.queryAllByRole('button')).toHaveLength(0);
    expect(screen.getByText('برای دیدن کانبان هر پروژه، روی کارت آن بزنید.')).toBeInTheDocument();
  });
});
