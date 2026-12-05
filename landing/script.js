/**
 * S.S.R. Filter Landing Page - Interactive Scripts
 * Author: S.S.R
 */

document.addEventListener('DOMContentLoaded', function () {
  // 1. Live Hero Filter Demo Interaction
  let pendingFilterCount = 1;
  const applyBtn = document.getElementById('demo-apply-btn');
  const resetBtn = document.getElementById('demo-reset-btn');
  const applyCountSpan = document.getElementById('demo-pending-count');
  const demoCheckboxes = document.querySelectorAll('.demo-check-item');
  const statusToast = document.getElementById('demo-toast-feedback');

  function updateDemoBadge() {
    if (applyCountSpan) {
      applyCountSpan.textContent = `(${pendingFilterCount})`;
    }
    if (applyBtn) {
      if (pendingFilterCount > 0) {
        applyBtn.style.opacity = '1';
        applyBtn.classList.add('has-pending');
      } else {
        applyBtn.classList.remove('has-pending');
      }
    }
  }

  demoCheckboxes.forEach((item) => {
    item.addEventListener('click', function () {
      const box = this.querySelector('.demo-check-box');
      if (box.classList.contains('checked')) {
        box.classList.remove('checked');
        box.innerHTML = '';
        pendingFilterCount = Math.max(0, pendingFilterCount - 1);
      } else {
        box.classList.add('checked');
        box.innerHTML = '✓';
        pendingFilterCount += 1;
      }
      updateDemoBadge();
    });
  });

  if (applyBtn) {
    applyBtn.addEventListener('click', function () {
      if (pendingFilterCount === 0) return;
      applyBtn.innerHTML = `<span>Filtering...</span> ⚡`;
      setTimeout(() => {
        applyBtn.innerHTML = `<span>Apply Filters</span> <span id="demo-pending-count">(0)</span>`;
        pendingFilterCount = 0;
        showToast('⚡ Instant AJAX query completed in 24ms! 18 products matched.');
      }, 350);
    });
  }

  if (resetBtn) {
    resetBtn.addEventListener('click', function () {
      demoCheckboxes.forEach((item) => {
        const box = item.querySelector('.demo-check-box');
        box.classList.remove('checked');
        box.innerHTML = '';
      });
      pendingFilterCount = 0;
      updateDemoBadge();
      showToast('Filters reset to default view.');
    });
  }

  function showToast(msg) {
    if (!statusToast) return;
    statusToast.textContent = msg;
    statusToast.style.display = 'block';
    statusToast.style.opacity = '1';
    setTimeout(() => {
      statusToast.style.opacity = '0';
      setTimeout(() => {
        statusToast.style.display = 'none';
      }, 300);
    }, 3200);
  }

  // 2. Functional Contact Email Sender
  const contactForm = document.getElementById('ssr-contact-form');
  const emailStatusBox = document.getElementById('email-status-box');
  const targetEmail = 'ssr.filter.team@gmail.com';

  if (contactForm) {
    contactForm.addEventListener('submit', function (e) {
      e.preventDefault();

      const name = document.getElementById('contact-name').value.trim();
      const email = document.getElementById('contact-email').value.trim();
      const topic = document.getElementById('contact-topic').value;
      const message = document.getElementById('contact-message').value.trim();

      if (!name || !email || !message) {
        alert('Please fill out all required fields before sending.');
        return;
      }

      // Format Email Subject & Body
      const emailSubject = `[S.S.R. Filter Inquiry] ${topic} - From ${name}`;
      const emailBody = `Hello S.S.R. Team,\n\nI have an inquiry regarding S.S.R. Filter / S.S.R. Filter Pro:\n\nName: ${name}\nEmail: ${email}\nTopic: ${topic}\n\nMessage:\n${message}\n\n---\nSent via S.S.R. Filter Landing Portal`;

      const encodedSubject = encodeURIComponent(emailSubject);
      const encodedBody = encodeURIComponent(emailBody);

      // Open Gmail directly in a new tab (not Outlook)
      const gmailUrl = `https://mail.google.com/mail/?view=cm&fs=1&to=${encodeURIComponent(targetEmail)}&su=${encodedSubject}&body=${encodedBody}`;
      
      const newTab = window.open(gmailUrl, '_blank');

      if (emailStatusBox) {
        emailStatusBox.innerHTML = `
          <div style="font-size: 1.1rem; font-weight: 700; margin-bottom: 0.5rem; color: #34d399;">
            ✓ Gmail Compose Opened!
          </div>
          <p style="margin-bottom: 0.75rem; color: #cbd5e1; line-height: 1.5;">
            Gmail has been opened in a new tab with your inquiry pre-filled. Simply review and click Send!
          </p>
          <div style="display: flex; gap: 0.75rem; justify-content: center; flex-wrap: wrap; margin-top: 0.85rem;">
            <a href="${gmailUrl}" target="_blank" rel="noopener noreferrer" class="btn-glass btn-primary" style="font-size: 0.85rem; padding: 0.45rem 1.25rem; text-decoration: none;">
              Open in Gmail Web ↗
            </a>
            <button type="button" id="copy-email-btn" class="btn-glass btn-secondary" style="font-size: 0.85rem; padding: 0.45rem 1.25rem;">
              Copy Support Email
            </button>
          </div>
        `;
        emailStatusBox.classList.add('active');

        // If popup was blocked, fallback to direct location or button
        if (!newTab || newTab.closed || typeof newTab.closed === 'undefined') {
          window.location.href = gmailUrl;
        }

        const copyBtn = document.getElementById('copy-email-btn');
        if (copyBtn) {
          copyBtn.addEventListener('click', function () {
            navigator.clipboard.writeText(targetEmail).then(() => {
              copyBtn.textContent = 'Copied: ' + targetEmail;
              setTimeout(() => {
                copyBtn.textContent = 'Copy Support Email';
              }, 2500);
            });
          });
        }
      }
    });
  }

  // 3. Pro Feature Notification Toast (similar to admin dashboard)
  const proTriggerButtons = document.querySelectorAll('.pro-coming-soon-trigger');
  proTriggerButtons.forEach((btn) => {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      const featureName = this.getAttribute('data-feature') || 'S.S.R. Filter Pro';
      showToast(`🚀 ${featureName} is currently in final development & launching soon!`);
    });
  });
});

