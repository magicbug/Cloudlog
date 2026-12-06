Cypress.Commands.add("login", () => {
	// Use environment variables or change these to your actual test credentials
	const username = Cypress.env('username') || "m0abc";
	const password = Cypress.env('password') || "demo";
	cy.visit("/index.php/user/login");
	cy.get('input[name="user_name"]').clear().type(username);
	cy.get('input[name="user_password"]').clear().type(password);
	cy.get('button[type="submit"]').click();
	cy.url({ timeout: 15000 }).should("include", "/dashboard");
});

// Custom command to wait for select elements to be populated
Cypress.Commands.add("waitForSelectOptions", (selector, minOptions = 1) => {
	cy.get(selector).should('be.visible');
	cy.get(`${selector} option`).should('have.length.greaterThan', minOptions);
});
