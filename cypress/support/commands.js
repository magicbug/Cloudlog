Cypress.Commands.add("dismissVersionDialogIfOpen", () => {
	cy.get("body").then(($body) => {
		if ($body.find("#versionDialogModal.show").length) {
			cy.get("#versionDialogModal").within(() => {
				cy.get("button")
					.contains(/Close|Don't show again/)
					.click({ force: true });
			});
			cy.get("#versionDialogModal").should("not.have.class", "show");
		}
	});
});

Cypress.Commands.add("login", () => {
	// Use environment variables or change these to your actual test credentials
	const username = Cypress.env('username') || "m0abc";
	const password = Cypress.env('password') || "demo";
	cy.visit("/index.php/user/login");
	cy.dismissVersionDialogIfOpen();
	cy.get('input[name="user_name"]').first().clear({ force: true }).type(username);
	cy.get("#floatingPassword").clear({ force: true }).type(password);
	cy.get('button[type="submit"]').click({ force: true });
	cy.url({ timeout: 15000 }).should("include", "/dashboard");
	cy.dismissVersionDialogIfOpen();
});

// Custom command to wait for select elements to be populated
Cypress.Commands.add("waitForSelectOptions", (selector, minOptions = 1) => {
	cy.get(selector).should('be.visible');
	cy.get(`${selector} option`).should('have.length.greaterThan', minOptions);
});
