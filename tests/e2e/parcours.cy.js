// Le navigateur utilise de vraies réponses HTTP, sans interception simulée.
describe('Crous-Fit : pages statiques et session', () => {
  it('protège les pages privées', () => {
    cy.clearLocalStorage();
    cy.visit('/portefeuille.html');
    cy.location('pathname').should('eq', '/connexion.html');
    cy.get('form').should('be.visible');
  });

  it('connecte un étudiant et affiche ses pages', () => {
    cy.visit('/connexion.html');
    cy.get('input[type=email]').type('etudiant@demo.test');
    cy.get('input[type=password]').type('etudiant123');
    cy.get('button[type=submit]').click();
    cy.location('pathname').should('not.eq', '/connexion.html');
    cy.window().its('localStorage').invoke('getItem', 'crousfit.token').should('be.a', 'string');
    for (const page of ['index', 'installations', 'planning', 'reservations', 'portefeuille']) {
      cy.visit('/' + page + '.html');
      cy.get('main').should('be.visible');
      cy.location('pathname').should('not.eq', '/connexion.html');
    }
    cy.visit('/installation.html?id=1');
    cy.get('main').should('contain.text', 'football');
  });

  it('inscrit un compte puis affiche ses crédits de bienvenue', () => {
    cy.visit('/inscription.html');
    cy.get('input[name=name]').type('Test navigateur');
    cy.get('input[type=email]').type('cypress-' + Date.now() + '@example.test');
    cy.get('input[type=password]').each(($input) => cy.wrap($input).type('TestPass123!'));
    cy.get('button[type=submit]').click();
    cy.location('pathname').should('not.eq', '/inscription.html');
    cy.visit('/portefeuille.html');
    cy.get('main').should('contain.text', '10');
  });

  it('connecte le personnel et affiche son espace', () => {
    cy.visit('/connexion.html');
    cy.get('input[type=email]').type('personnel@demo.test');
    cy.get('input[type=password]').type('personnel123');
    cy.get('button[type=submit]').click();
    cy.location('pathname').should('not.eq', '/connexion.html');
    cy.visit('/personnel.html');
    cy.get('main').should('be.visible');
    cy.location('pathname').should('eq', '/personnel.html');
  });
});
