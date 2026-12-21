# ইউজার ম্যানুয়াল

দোকানের মালিক, ম্যানেজার আর স্টাফদের জন্য পুরো সফটওয়্যারের বাংলা নির্দেশিকা। কোনো দোকানের নাম নেই, তাই যেকোনো ক্লায়েন্টকে দেয়া যায়।

| ফাইল | কী |
|---|---|
| `user-manual.pdf` | প্রিন্ট বা পাঠানোর জন্য (A4) |
| `user-manual.docx` | Word-এ এডিট করার জন্য |
| `user-manual.html` | ব্রাউজারে খোলার জন্য (নিচের ভাগগুলো জোড়া) |
| `parts/*.html` | মূল লেখা: এখানেই বদলাতে হবে |

## নতুন ফিচার এলে আবার বানানো
1. `parts/`-এর সংশ্লিষ্ট ফাইলে লেখা বদলান (বোতাম/মেনুর নাম কোড থেকে মিলিয়ে)।
2. জোড়া লাগানো: `cat parts/01-start.html parts/02-sales.html parts/03-stock.html parts/04-accounts.html parts/05-reference.html > user-manual.html`
3. PDF: `msedge --headless=new --no-pdf-header-footer --print-to-pdf=<পথ>\user-manual.pdf file:///<পথ>/user-manual.html`
4. Word: `class="steps"` আর `class="toc"` সরানো একটা কপি MS Word দিয়ে খুলে `.docx` হিসেবে সেভ (PowerShell `Word.Application` COM, `SaveAs2(..., 16)`)।
