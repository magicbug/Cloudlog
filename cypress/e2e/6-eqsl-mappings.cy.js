describe("eQSL mapping management", () => {
	beforeEach(() => {
		cy.login();
	});

	it("shows the mappings management page", () => {
		cy.visit("/index.php/eqsl/mappings");
		cy.contains("eQSL Mappings").should("be.visible");
		cy.contains("Configured Mappings").should("be.visible");
		cy.get('form[action*="eqsl/save_mapping"]').should("exist");
	});

	it("shows mappings tab in import and export pages", () => {
		cy.visit("/index.php/eqsl/import");
		cy.get('a[href*="eqsl/mappings"]').should("exist");

		cy.visit("/index.php/eqsl/export");
		cy.url().should("include", "/eqsl/export");
		cy.contains("eQSL QSO Upload").should("be.visible");
		cy.get('a[href*="eqsl/mappings"]').should("exist");
		cy.get("body").then(($body) => {
			const hasPendingTable = $body.find("table.qsotable").length > 0;
			const hasEmptyState = $body
				.text()
				.includes("There are no QSOs that need to be sent to eQSL at this time");
			expect(hasPendingTable || hasEmptyState, "pending table or empty-state message").to.be.true;
		});
	});
});
