const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'popup-forms.js'), 'utf8');

function createForm(fields) {
    const listeners = {};
    const button = { textContent: 'Submit', disabled: false };
    return {
        fields,
        button,
        addEventListener(event, callback) { listeners[event] = callback; },
        querySelector() { return button; },
        submit() { listeners.submit({ preventDefault() {} }); }
    };
}

for (const [formId, formType, fields] of [
    ['ddEnquireForm', 'enquiry', {
        fullName: 'Test User', email: 'test@example.com', phone: '1234567890',
        countryCode: '+91', courseInterest: 'MBA'
    }],
    ['ddCounsellingForm', 'counselling', {
        fullName: 'Test User', email: 'test@example.com', phone: '1234567890'
    }]
]) {
    test(`${formId} submits the expected form type`, async () => {
        const form = createForm(fields);
        const formWrap = { style: {} };
        const success = { classList: { add(value) { this.value = value; } } };
        const elements = {
            [formId]: form,
            [`${formId}Wrap`]: formWrap,
            [formId.replace('Form', 'Success')]: success
        };
        let request;

        vm.runInNewContext(script, {
            document: {
                getElementById(id) { return elements[id] || null; },
                addEventListener() {},
                querySelectorAll() { return []; }
            },
            window: { location: { pathname: '/amity-online-university', href: 'https://example.com/amity-online-university' } },
            localStorage: { getItem() { return String(Date.now()); } },
            FormData: class {
                constructor(currentForm) { this.fields = currentForm.fields; }
                forEach(callback) { Object.entries(this.fields).forEach(([key, value]) => callback(value, key)); }
            },
            fetch(url, options) {
                request = { url, options };
                return Promise.resolve({ json: () => Promise.resolve({ success: true }) });
            },
            console: { log() {}, error() {} },
            setTimeout() {},
            alert(message) { throw new Error(message); }
        });

        form.submit();
        await new Promise(resolve => setImmediate(resolve));

        assert.equal(request.url, 'api/save-popup-enquiry.php');
        assert.equal(request.options.method, 'POST');
        assert.equal(JSON.parse(request.options.body).formType, formType);
        assert.equal(formWrap.style.display, 'none');
        assert.equal(success.classList.value, 'active');
        assert.equal(form.button.disabled, false);
    });
}
