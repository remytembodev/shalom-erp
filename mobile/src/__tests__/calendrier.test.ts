import { grilleMois } from '../ui';

describe('grilleMois', () => {
  it('commence le lundi : décembre 2026 débute un mardi (une case vide)', () => {
    const g = grilleMois(2026, 11);
    expect(g[0]).toBeNull();
    expect(g[1]).toBe(1);
    expect(g.filter((j) => j !== null)).toHaveLength(31);
  });
  it('gère février bissextile et un mois débutant un dimanche', () => {
    expect(grilleMois(2028, 1).filter(Boolean)).toHaveLength(29);
    const mars2026 = grilleMois(2026, 2); // 1er mars 2026 : dimanche
    expect(mars2026.slice(0, 6).every((j) => j === null)).toBe(true);
    expect(mars2026[6]).toBe(1);
  });
});
